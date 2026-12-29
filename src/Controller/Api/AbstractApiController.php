<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Api;

use CrudKit\Bundle\EventListener\Api\ApiExceptionSubscriber;
use CrudKit\Bundle\Security\Http\ClientIp;
use CrudKit\Bundle\User\InvalidUserException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * What every controller of the JSON API shares: rate limit, API role, JSON body, violations.
 */
abstract class AbstractApiController extends AbstractController
{
    private const int MAX_JSON_DEPTH = 32;

    private RateLimiterFactoryInterface $limiter;
    private RequestStack $requestStack;
    private string $apiRole;

    #[Required]
    public function setApiServices(
        #[Target('crud_kit_api.limiter')]
        RateLimiterFactoryInterface $limiter,
        RequestStack $requestStack,
        #[Autowire(param: 'crud_kit.api.role')]
        string $apiRole,
    ): void {
        $this->limiter = $limiter;
        $this->requestStack = $requestStack;
        $this->apiRole = $apiRole;
    }

    /**
     * @param array<mixed> $headers
     * @param array<mixed> $context
     */
    protected function json(mixed $data, int $status = 200, array $headers = [], array $context = []): JsonResponse
    {
        return new JsonResponse($data, $status, $headers);
    }

    /**
     * Rate limit first (refusals count too), then the API role, before anything about resources.
     */
    protected function guard(): void
    {
        $this->throttle();
        if (!$this->isGranted($this->apiRole)) {
            throw $this->createAccessDeniedException();
        }
    }

    protected function throttle(): void
    {
        $user = $this->getUser();
        // Anonymous calls (login, registration) by client: one must not use up the others'
        $limit = $this->limiter->create($user?->getUserIdentifier() ?? 'ip-' . ClientIp::network($this->requestStack->getMainRequest()?->getClientIp()))->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()));
        }
    }

    /**
     * The JSON object of the body.
     *
     * @return array<mixed>
     */
    protected static function payload(Request $request): array
    {
        if ('json' !== $request->getContentTypeFormat()) {
            throw new UnsupportedMediaTypeHttpException('Send application/json.');
        }

        try {
            $data = json_decode($request->getContent(), true, self::MAX_JSON_DEPTH, \JSON_THROW_ON_ERROR | \JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            throw new BadRequestHttpException('Malformed JSON.', previous: $e);
        }
        if (!\is_array($data) || array_is_list($data) && [] !== $data) {
            throw new BadRequestHttpException('Send a JSON object.');
        }

        return $data;
    }

    /**
     * A text of the body, '' when missing.
     *
     * @param array<mixed> $data
     */
    protected static function text(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return \is_string($value) ? $value : throw new BadRequestHttpException(\sprintf('"%s" must be a string.', $key));
    }

    /**
     * Forms expect submitted values as strings, the way a browser sends them.
     *
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    protected static function scalarsToStrings(array $data): array
    {
        foreach ($data as $key => $value) {
            $data[$key] = match (true) {
                \is_array($value) => self::scalarsToStrings($value),
                true === $value => '1',
                false === $value => null,
                \is_int($value), \is_float($value) => (string) $value,
                default => $value,
            };
        }

        return $data;
    }

    /**
     * @template T
     *
     * @param FormInterface<T> $form
     */
    protected static function violations(FormInterface $form): JsonResponse
    {
        $violations = [];
        foreach ($form->getErrors(true) as $error) {
            if ($error instanceof FormError) {
                $violations[] = ['field' => $error->getOrigin()?->getName() ?? '', 'message' => $error->getMessage()];
            }
        }

        return ApiExceptionSubscriber::problem(Response::HTTP_UNPROCESSABLE_ENTITY, extra: ['violations' => $violations]);
    }

    protected static function violation(string $field, string $message): JsonResponse
    {
        return ApiExceptionSubscriber::problem(Response::HTTP_UNPROCESSABLE_ENTITY, extra: ['violations' => [['field' => $field, 'message' => $message]]]);
    }

    /**
     * Refuses the fields a call does not take, null when there are none.
     *
     * @param array<mixed> $data
     */
    protected static function unexpected(array $data, string ...$allowed): ?JsonResponse
    {
        $field = array_key_first(array_diff_key($data, array_flip($allowed)));

        return null === $field ? null : self::violation((string) $field, 'This field was not expected.');
    }

    /**
     * A list of texts of the body, null when missing.
     *
     * @param array<mixed> $data
     *
     * @return list<string>|null
     */
    protected static function texts(array $data, string $key): ?array
    {
        if (!\array_key_exists($key, $data)) {
            return null;
        }
        $value = $data[$key];
        if (!\is_array($value) || !array_is_list($value) || !array_all($value, static fn (mixed $text): bool => \is_string($text))) {
            throw new BadRequestHttpException(\sprintf('"%s" must be a list of strings.', $key));
        }

        return array_values(array_filter($value, \is_string(...)));
    }

    protected static function invalidUser(InvalidUserException $exception, string $field): JsonResponse
    {
        $violations = [];
        foreach ($exception->violations as $violation) {
            $path = $violation->getPropertyPath();
            $violations[] = ['field' => '' === $path ? $field : $path, 'message' => (string) $violation->getMessage()];
        }

        return ApiExceptionSubscriber::problem(Response::HTTP_UNPROCESSABLE_ENTITY, extra: ['violations' => $violations]);
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Twig\Audit;

use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Resource\ResourceSubject;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

final class AuditExtension
{
    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly EntityManagerInterface $entityManager,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Page of the item a line of the log is about, when it still exists and the user may see it.
     */
    #[AsTwigFunction('core_audit_item_url')]
    public function itemUrl(AuditEntry $entry): ?string
    {
        $type = $entry->getEntityType();
        $id = $entry->getEntityId();
        if (null === $type || null === $id || !$this->registry->has($type)) {
            return null;
        }
        $definition = $this->registry->get($type);
        if (!$definition->hasAction(Action::Show)) {
            return null;
        }

        try {
            $item = $this->entityManager->find($definition->getEntityClass(), $id);
        } catch (ConversionException) {
            return null;
        }
        if (null === $item || !$this->authorizationChecker->isGranted(Action::Show->attribute(), new ResourceSubject($definition, $item))) {
            return null;
        }

        return $this->urlGenerator->generate($definition->routeName(Action::Show), ['id' => $id]);
    }

    /**
     * A value stored in the log (scalar, or list for a JSON column), as text.
     */
    #[AsTwigFilter('core_audit_value')]
    public function value(mixed $value): string
    {
        return match (true) {
            null === $value, '' === $value => '—',
            \is_bool($value) => $this->translator->trans($value ? 'core.yes' : 'core.no', [], 'CrudKit'),
            \is_scalar($value) => (string) $value,
            \is_array($value) => [] === $value ? '[]' : (string) json_encode($value, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            default => '…',
        };
    }
}

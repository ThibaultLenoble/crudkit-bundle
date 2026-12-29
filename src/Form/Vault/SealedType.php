<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Form\Vault;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Vault\SealedValue;
use CrudKit\Bundle\Vault\VaultManager;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Event\PostSubmitEvent;
use Symfony\Component\Form\Event\PreSubmitEvent;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Field of a #[Sealed] property. The browser seals what is typed, the form only sends the result:
 * the input the person types in has no name. Someone else's value cannot be changed nor erased.
 *
 * @extends AbstractType<string>
 */
final class SealedType extends AbstractType
{
    public function __construct(
        private readonly VaultManager $vaults,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'crud_kit.vault.enabled')]
        private readonly bool $enabled,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (!$this->enabled) {
            throw new \LogicException('SealedType needs crud_kit.vault.');
        }

        $refusal = null;
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (PreSubmitEvent $event) use (&$refusal): void {
            $old = $event->getForm()->getData();
            $refusal = $this->refusal(\is_string($old) && '' !== $old ? $old : null, \in_array($event->getData(), [null, ''], true) ? null : $event->getData());
        });
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (PostSubmitEvent $event) use (&$refusal): void {
            if (null !== $refusal) {
                $event->getForm()->addError(new FormError($this->translator->trans($refusal, [], 'CrudKit')));
            }
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $sealed = SealedValue::parse($form->getData());
        $view->vars['multiline'] = true === ($options['multiline'] ?? null);
        $view->vars['readonly'] = $sealed instanceof SealedValue && $sealed->owner !== $this->user()?->getId()->toRfc4122();
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['multiline' => true, 'error_bubbling' => false]);
        $resolver->setAllowedTypes('multiline', 'bool');
    }

    public function getParent(): string
    {
        return HiddenType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'core_sealed';
    }

    private function refusal(?string $old, mixed $new): ?string
    {
        $user = $this->user();
        $sealed = SealedValue::parse($old);

        return match (true) {
            $new === $old => null,
            !$user instanceof AbstractUser => 'core.vault.not_yours',
            $sealed instanceof SealedValue && $sealed->owner !== $user->getId()->toRfc4122() => 'core.vault.not_yours',
            null === $new => null,
            default => $this->vaults->refusal($new, $user),
        };
    }

    private function user(): ?AbstractUser
    {
        $user = $this->security->getUser();

        return $user instanceof AbstractUser ? $user : null;
    }
}

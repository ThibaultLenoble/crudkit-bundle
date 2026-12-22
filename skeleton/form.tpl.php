<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $v['namespace'] ?>\Form;

<?php foreach ($v['uses'] as $use) { ?>
use <?= $use ?>;
<?php } ?>

/**
 * Explicit whitelist of the editable fields: a field missing here can never be submitted.
 *
 * @extends AbstractType<<?= $v['class'] ?>>
 */
final class <?= $v['class'] ?>Type extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
<?php foreach ($v['fields'] as $field) { ?>
            ->add('<?= $field['name'] ?>', <?= $field['type'] ?>::class<?= '' === $field['options'] ? '' : ', [' . $field['options'] . ']' ?>)
<?php } ?>
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => <?= $v['class'] ?>::class]);
    }
}

<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $v['namespace'] ?>\Entity;

<?php foreach ($v['uses'] as $use) { ?>
use <?= $use ?>;
<?php } ?>

#[ORM\Entity]
<?php foreach ($v['indexes'] as $index) { ?>
#[ORM\Index(fields: ['<?= $index ?>'])]
<?php } ?>
class <?= $v['class'] ?>

{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;
<?php foreach ($v['fields'] as $field) { ?>

<?php foreach ($field['attributes'] as $attribute) { ?>
    #[<?= $attribute ?>]
<?php } ?>
    private <?= $field['propertyType'] ?> $<?= $field['name'] ?> = <?= $field['default'] ?>;
<?php } ?>

    public function __construct()
    {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }
<?php foreach ($v['fields'] as $field) { ?>

    public function <?= $field['getter'] ?>(): <?= $field['propertyType'] ?>

    {
        return $this-><?= $field['name'] ?>;
    }

    public function <?= $field['setter'] ?>(<?= $field['propertyType'] ?> $<?= $field['name'] ?>): static
    {
        $this-><?= $field['name'] ?> = $<?= $field['name'] ?>;

        return $this;
    }
<?php } ?>
}

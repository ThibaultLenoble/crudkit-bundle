<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $v['namespace'] ?>\Resource;

use <?= $v['namespace'] ?>\Entity\<?= $v['class'] ?>;
use <?= $v['namespace'] ?>\Form\<?= $v['class'] ?>Type;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceInterface;

final class <?= $v['class'] ?>Resource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('<?= $v['name'] ?>', <?= $v['class'] ?>::class)
            ->form(<?= $v['class'] ?>Type::class)
<?php foreach ($v['list'] as $field) { ?>
            ->listField('<?= $field['path'] ?>'<?= $field['sortable'] ? ', sortable: true' : '' ?>)
<?php } ?>
<?php foreach ($v['show'] as $path) { ?>
            ->showField('<?= $path ?>')
<?php } ?>
<?php if ([] !== $v['search']) { ?>
            ->search(<?= implode(', ', array_map(static fn (string $path): string => "'" . $path . "'", $v['search'])) ?>)
<?php } ?>
<?php if (null !== $v['sortBy']) { ?>
            ->sortBy('<?= $v['sortBy'] ?>')
<?php } ?>
<?php if ($v['api']) { ?>
            ->api()
<?php } ?>
        ;
    }
}

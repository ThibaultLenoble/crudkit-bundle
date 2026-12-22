<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Form;

use Symfony\Component\Form\FormInterface;
use Tlenoble\CoreBundle\Form\Type\SectionType;

/**
 * Sections only lay a form out: the API and its description see the fields of a form flat,
 * whatever the sections that hold them.
 */
final class FormSections
{
    /**
     * @param FormInterface<mixed> $form
     */
    public static function isSection(FormInterface $form): bool
    {
        return $form->getConfig()->getType()->getInnerType() instanceof SectionType;
    }

    /**
     * The fields of a form, those of its sections included, by name.
     *
     * @param FormInterface<mixed> $form
     *
     * @return array<string, FormInterface<mixed>>
     */
    public static function fields(FormInterface $form): array
    {
        $fields = [];
        foreach ($form as $child) {
            $fields += self::isSection($child) ? self::fields($child) : [$child->getName() => $child];
        }

        return $fields;
    }

    /**
     * Flat data (a JSON payload) put under the sections of the form, as the form expects it.
     * A key that is no field stays where it is, and the form refuses it.
     *
     * @param FormInterface<mixed> $form
     * @param array<mixed>         $data
     *
     * @return array<mixed>
     */
    public static function nest(FormInterface $form, array $data): array
    {
        foreach ($form as $child) {
            if (!self::isSection($child)) {
                continue;
            }
            $section = [];
            foreach (array_keys(self::fields($child)) as $name) {
                if (\array_key_exists($name, $data)) {
                    $section[$name] = $data[$name];
                    unset($data[$name]);
                }
            }
            if ([] !== $section) {
                $data[$child->getName()] = self::nest($child, $section);
            }
        }

        return $data;
    }
}

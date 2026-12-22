<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Forms;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Tlenoble\CoreBundle\Form\Extension\FieldWidthExtension;

final class FieldWidthExtensionTest extends TestCase
{
    public function testWidthReachesTheView(): void
    {
        $factory = Forms::createFormFactoryBuilder()->addTypeExtension(new FieldWidthExtension())->getFormFactory();

        self::assertSame('third', $factory->create(TextType::class, null, ['width' => 'third'])->createView()->vars['width'] ?? null);
        self::assertSame('full', $factory->create(TextType::class)->createView()->vars['width'] ?? null);
    }

    public function testUnknownWidthIsRejected(): void
    {
        $factory = Forms::createFormFactoryBuilder()->addTypeExtension(new FieldWidthExtension())->getFormFactory();

        $this->expectException(InvalidOptionsException::class);

        // Becomes a CSS class: only the listed values
        $factory->create(TextType::class, null, ['width' => 'half" onclick="x']);
    }
}

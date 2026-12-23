<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Tlenoble\CoreBundle\EventListener\Http\SecurityHeadersSubscriber;
use Tlenoble\CoreBundle\Maker\MakeResourceCommand;
use Tlenoble\CoreBundle\Tests\App\Entity\User;
use Tlenoble\CoreBundle\TlenobleCoreBundle;

final class BundleConfigurationTest extends TestCase
{
    public function testRoutePrefixDefaultsToAdmin(): void
    {
        self::assertSame('/admin', $this->load([])->getParameter('tlenoble_core.route_prefix'));
    }

    public function testRoutePrefixCanBeChanged(): void
    {
        self::assertSame('/back-office/v2', $this->load(['route_prefix' => '/back-office/v2'])->getParameter('tlenoble_core.route_prefix'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidRoutePrefixes(): iterable
    {
        yield 'no leading slash' => ['admin'];
        yield 'trailing slash' => ['/admin/'];
        yield 'absolute URL' => ['https://evil.example/admin'];
        yield 'protocol-relative URL' => ['//evil.example'];
        yield 'path traversal' => ['/admin/../secret'];
        yield 'query string' => ['/admin?x=1'];
        yield 'uppercase' => ['/Admin'];
    }

    #[DataProvider('invalidRoutePrefixes')]
    public function testUnsafeRoutePrefixIsRejected(string $prefix): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['route_prefix' => $prefix]);
    }

    /**
     * @return iterable<string, array{array<string, list<string>>}>
     */
    public static function unsafeCspSources(): iterable
    {
        yield 'unsafe-inline' => [['script-src' => ["'unsafe-inline'"]]];
        yield 'unsafe-eval, any case' => [['script-src' => ["'UNSAFE-EVAL'"]]];
        yield 'wildcard' => [['img-src' => ['*']]];
        yield 'any https origin' => [['connect-src' => ['https:']]];
        yield 'data scripts' => [['script-src' => ['data:']]];
        yield 'unknown directive' => [['script-src-elem' => ["'self'"]]];
    }

    /**
     * @param array<string, list<string>> $csp
     */
    #[DataProvider('unsafeCspSources')]
    public function testUnsafeCspIsRejected(array $csp): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['security_headers' => ['csp' => $csp]]);
    }

    public function testUserClassMustExtendTheCoreUser(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['user_class' => \stdClass::class]);
    }

    public function testSecurityHeadersCanBeDisabled(): void
    {
        self::assertFalse($this->load(['security_headers' => false])->has(SecurityHeadersSubscriber::class));
        self::assertTrue($this->load([])->has(SecurityHeadersSubscriber::class));
    }

    public function testBrandIsReadFromTheConfiguration(): void
    {
        $brand = $this->load(['brand' => ['name' => 'Acme', 'logo' => 'images/logo.svg', 'color' => '#0F766E']])->getParameter('tlenoble_core.brand');

        self::assertSame(['name' => 'Acme', 'logo' => 'images/logo.svg', 'color' => '#0f766e'], $brand);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function unsafeBrands(): iterable
    {
        // The colour is written into a <style> tag: anything but #rrggbb could inject CSS
        yield 'css injection' => [['color' => 'red}body{display:none']];
        yield 'named colour' => [['color' => 'red']];
        yield 'short hex' => [['color' => '#fff']];
        yield 'logo url' => [['logo' => 'https://evil.example/logo.svg']];
        yield 'logo traversal' => [['logo' => '../../config/secrets.svg']];
        yield 'logo quote' => [['logo' => 'logo.svg" onerror="x']];
    }

    /**
     * @param array<string, string> $brand
     */
    #[DataProvider('unsafeBrands')]
    public function testUnsafeBrandIsRejected(array $brand): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['brand' => $brand]);
    }

    public function testCodeGeneratorExistsInDebugOnly(): void
    {
        self::assertFalse($this->load([], debug: false)->has(MakeResourceCommand::class));
        self::assertTrue($this->load([], debug: true)->has(MakeResourceCommand::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config, bool $debug = false): ContainerBuilder
    {
        $container = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir(), 'kernel.debug' => $debug]));
        $bundle = new TlenobleCoreBundle();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        $extension->load([['user_class' => User::class], $config], $container);

        return $container;
    }
}

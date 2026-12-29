<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit;

use CrudKit\Bundle\CrudKitBundle;
use CrudKit\Bundle\EventListener\Http\SecurityHeadersSubscriber;
use CrudKit\Bundle\Maker\MakeResourceCommand;
use CrudKit\Bundle\Security\Http\ContentSecurityPolicy;
use CrudKit\Bundle\Tests\App\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

final class BundleConfigurationTest extends TestCase
{
    public function testRoutePrefixDefaultsToAdmin(): void
    {
        self::assertSame('/admin', $this->load([])->getParameter('crud_kit.route_prefix'));
    }

    public function testRoutePrefixCanBeChanged(): void
    {
        self::assertSame('/back-office/v2', $this->load(['route_prefix' => '/back-office/v2'])->getParameter('crud_kit.route_prefix'));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[TestWith([[], true])]
    #[TestWith([['encryption' => ['index_key' => 'key']], false])]
    #[TestWith([['encryption' => ['index_key' => 'key'], 'two_factor' => ['require_password' => true]], true])]
    #[TestWith([['two_factor' => ['require_password' => false]], false])]
    public function testCodeReplacesThePasswordOnlyWhenItsSecretIsEncrypted(array $config, bool $passwordNeeded): void
    {
        self::assertSame($passwordNeeded, $this->load($config)->getParameter('crud_kit.two_factor.require_password'));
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

    public function testApiPrefixFollowsTheRoutePrefixUnlessSet(): void
    {
        self::assertSame('/bo/api', $this->load(['route_prefix' => '/bo'])->getParameter('crud_kit.api.prefix'));
        self::assertSame('/api', $this->load(['api' => ['prefix' => '/api']])->getParameter('crud_kit.api.prefix'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidHeadlessOptions(): iterable
    {
        yield 'API prefix' => [['api' => ['prefix' => 'https://evil.example']], 'API prefix'];
        yield 'same prefixes' => [['api' => ['prefix' => '/admin']], 'must differ'];
        yield 'e-mails to a missing page' => [['admin' => false, 'password_reset' => ['from_email' => 'a@example.com']], 'password_reset.url'];
        yield 'link without the token' => [['password_reset' => ['from_email' => 'a@example.com', 'url' => 'https://app.example.com']], '{token}'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidHeadlessOptions')]
    public function testInvalidHeadlessOptionsAreRejected(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

        $this->load($config);
    }

    public function testCspSourcesReachThePolicy(): void
    {
        $csp = ['style-src' => ['https://fonts.example'], 'font-src' => ['https://fonts.example']];

        $policy = $this->load(['security_headers' => ['csp' => $csp]])->getDefinition(ContentSecurityPolicy::class);

        self::assertSame($csp, $policy->getArgument('$extraSources'));
    }

    /**
     * @return iterable<string, array{array<string, list<string>>, string}>
     */
    public static function unsafeCspSources(): iterable
    {
        yield 'unsafe-inline' => [['script-src' => ["'unsafe-inline'"]], 'is not allowed'];
        yield 'unsafe-eval, any case' => [['script-src' => ["'UNSAFE-EVAL'"]], 'is not allowed'];
        yield 'wildcard' => [['img-src' => ['*']], 'is not allowed'];
        yield 'any https origin' => [['connect-src' => ['https:']], 'is not allowed'];
        yield 'data scripts' => [['script-src' => ['data:']], 'is not allowed'];
        yield 'unknown directive' => [['script-src-elem' => ["'self'"]], 'Unknown CSP directive'];
    }

    /**
     * @param array<string, list<string>> $csp
     */
    #[DataProvider('unsafeCspSources')]
    public function testUnsafeCspIsRejected(array $csp, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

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
        $brand = $this->load(['brand' => ['name' => 'Acme', 'logo' => 'images/logo.svg', 'color' => '#0F766E']])->getParameter('crud_kit.brand');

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
        $bundle = new CrudKitBundle();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        $extension->load([['user_class' => User::class], $config], $container);

        return $container;
    }
}

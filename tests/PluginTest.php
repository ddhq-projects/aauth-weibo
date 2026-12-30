<?php

declare(strict_types=1);

namespace AAuthWeibo\Tests;

use AAuth\Config\Schema;
use AAuth\Social\ProviderRegistry;
use AAuthWeibo\Plugin;
use PHPUnit\Framework\TestCase;

final class PluginTest extends TestCase
{
    public function testSchemaDefinitionsAreRegisteredAndUnique(): void
    {
        self::assertNotSame([], Schema::definition('AAUTH_WEIBO_CLIENT_ID'));
        self::assertSame('', Schema::definition('AAUTH_WEIBO_SCOPE')['default'] ?? null);
        self::assertSame([], Schema::definition('AAUTH_WEIBO_REDIRECT_URI'));

        $this->expectException(\InvalidArgumentException::class);
        Schema::register(Plugin::definitions());
    }

    public function testAdminProvidersListsWeiboFieldsAtOrder100(): void
    {
        $providers = Plugin::adminProviders([]);

        self::assertSame(['weibo'], array_column($providers, 'id'));
        self::assertSame('Weibo', $providers[0]['label']);
        self::assertSame(100, $providers[0]['order']);
        self::assertArrayHasKey('CLIENT_ID', $providers[0]['fields']);
        self::assertArrayHasKey('CLIENT_SECRET', $providers[0]['fields']);
        self::assertArrayHasKey('SCOPE', $providers[0]['fields']);
        self::assertStringContainsString('Weibo Open Platform', implode(' ', $providers[0]['instructions']));
    }

    public function testProviderIconsPointToAddonAssets(): void
    {
        $icons = Plugin::providerIcons([]);

        self::assertSame(['weibo'], array_keys($icons));
        self::assertFileExists((string) $icons['weibo']['file_path']);
        self::assertStringContainsString('aauth-weibo/assets/icons/weibo.svg', (string) $icons['weibo']['file_path']);
    }

    public function testRegistersActiveAddonEntryForCoreAddonsSection(): void
    {
        $addons = Plugin::registerAddon([]);

        self::assertTrue($addons['weibo']['active']);
        self::assertFalse($addons['weibo']['external']);
        self::assertSame('AAuth Weibo', $addons['weibo']['label']);
        self::assertStringContainsString('#aauth-provider-weibo', $addons['weibo']['url']);
    }

    public function testIncompatibilityIsNullWhenCoreContractIsAvailable(): void
    {
        self::assertNull(Plugin::incompatibility());
    }

    public function testRegisterProvidersRejectsWrongContractVersionWithoutTouchingRegistry(): void
    {
        $registry = new ProviderRegistry();
        Plugin::registerProviders($registry, '999');

        self::assertSame([], $registry->all());
        self::assertNotSame([], Plugin::notices());
    }
}

<?php

declare(strict_types=1);

namespace AAuthWeibo;

use AAuth\Config\Schema;
use AAuth\Social\CoreApi;
use AAuth\Social\ProviderRegistry;
use AAuthWeibo\Providers\WeiboProvider;
use InvalidArgumentException;

final class Plugin
{
    public const CONTRACT_VERSION = '1';
    public const MIN_CORE_VERSION = '0.3.0';

    /** @var list<string> */
    private static array $notices = [];

    public static function boot(): void
    {
        add_action('admin_notices', [self::class, 'renderNotices']);
        $reason = self::incompatibility();

        if ($reason !== null) {
            self::$notices[] = $reason;

            return;
        }

        CoreApi::registerSchema(self::definitions());

        add_filter('aauth/settings/addons', [self::class, 'registerAddon']);
        add_filter('aauth/settings/providers', [self::class, 'adminProviders']);
        add_filter('aauth/social/provider_icons', [self::class, 'providerIcons']);
        add_action('aauth/social/register_providers', [self::class, 'registerProviders'], 10, 2);

        if (did_action('aauth/social/register_providers')) {
            self::registerProviders(CoreApi::providers(), CoreApi::VERSION);
        }
    }

    /**
     * Returns the reason the addon cannot load, or null when compatible.
     * Checked before any addon runtime class is instantiated.
     */
    public static function incompatibility(): ?string
    {
        if (version_compare(PHP_VERSION, '8.2', '<')) {
            return 'AAuth Weibo requires PHP 8.2 or newer.';
        }

        if (! defined('AAUTH_VERSION') || ! class_exists(CoreApi::class)) {
            return 'AAuth Weibo requires the AAuth core plugin with Social Login support.';
        }

        if (version_compare((string) AAUTH_VERSION, self::MIN_CORE_VERSION, '<')) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Admin notice text, escaped by caller.
            return sprintf('AAuth Weibo requires AAuth core %s or newer (found %s).', self::MIN_CORE_VERSION, (string) AAUTH_VERSION);
        }

        if (CoreApi::VERSION !== self::CONTRACT_VERSION || ! CoreApi::isCompatible(self::CONTRACT_VERSION)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Admin notice text, escaped by caller.
            return sprintf('AAuth Weibo requires AAuth social contract v%s (found v%s).', self::CONTRACT_VERSION, CoreApi::VERSION);
        }

        return null;
    }

    /**
     * Addon config schema; same constant -> env -> admin -> default cascade.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'AAUTH_WEIBO_ENABLED' => ['default' => false, 'type' => 'bool'],
            'AAUTH_WEIBO_CLIENT_ID' => ['default' => '', 'type' => 'string'],
            'AAUTH_WEIBO_CLIENT_SECRET' => ['default' => '', 'type' => 'string', 'secret' => true],
            'AAUTH_WEIBO_SCOPE' => ['default' => '', 'type' => 'string'],
        ];
    }

    /**
     * @param array<string, mixed> $addons
     * @return array<string, mixed>
     */
    public static function registerAddon(array $addons): array
    {
        $addons['weibo'] = array_merge($addons['weibo'] ?? [], [
            'id' => 'weibo',
            'label' => 'AAuth Weibo',
            'description' => __('Weibo social login provider addon.', 'aauth-weibo'),
            'url' => admin_url('options-general.php?page=aauth&tab=connections#aauth-provider-weibo'),
            'link_label' => __('Open provider settings', 'aauth-weibo'),
            'active' => true,
            'external' => false,
        ]);

        return $addons;
    }

    /**
     * @return list<string>
     */
    public static function instructions(): array
    {
        return [
            sprintf(
                /* translators: %s: link to Weibo Open Platform console. */
                __('Open %s and create a website application.', 'aauth-weibo'),
                '<a href="https://open.weibo.com/" target="_blank" rel="noopener noreferrer">' . esc_html__('Weibo Open Platform', 'aauth-weibo') . '</a>'
            ),
            __('Add the exact callback URI below to the allowed redirect URIs.', 'aauth-weibo'),
            __('Copy the App Key and App Secret into the Client ID and Client secret fields below. Keep scope empty for the basic profile, enable the provider and save. Weibo email is not verified, so existing links and account linking work, but new-account registration is disabled by core policy.', 'aauth-weibo'),
        ];
    }

    /**
     * @param array<string, mixed> $providers
     * @return array<string, mixed>
     */
    public static function adminProviders(array $providers): array
    {
        $providers[] = [
            'id' => 'weibo',
            'label' => 'Weibo',
            'order' => 100,
            'instructions' => self::instructions(),
            'fields' => [
                'ENABLED' => __('Enable provider', 'aauth-weibo'),
                'CLIENT_ID' => __('Client ID (App Key)', 'aauth-weibo'),
                'CLIENT_SECRET' => __('Client secret (App Secret)', 'aauth-weibo'),
                'SCOPE' => __('Scope', 'aauth-weibo'),
            ],
        ];

        return $providers;
    }

    /**
     * @param array<string, array<string, mixed>> $icons
     * @return array<string, array<string, mixed>>
     */
    public static function providerIcons(array $icons): array
    {
        $basePath = defined('AAUTH_WEIBO_PATH') ? (string) AAUTH_WEIBO_PATH : dirname(__DIR__) . '/';

        $icons['weibo'] = [
            'label' => 'Weibo',
            'file_path' => $basePath . 'assets/icons/weibo.svg',
        ];

        return $icons;
    }

    public static function registerProviders(ProviderRegistry $registry, string $contractVersion): void
    {
        if ($contractVersion !== self::CONTRACT_VERSION) {
            self::$notices[] = sprintf(
                'AAuth Weibo skipped provider registration: contract v%s is not supported.',
                $contractVersion
            );

            return;
        }

        try {
            $registry->register(new WeiboProvider(CoreApi::config(), CoreApi::http()));
        } catch (InvalidArgumentException $exception) {
            self::$notices[] = $exception->getMessage();
        } catch (\Throwable $exception) {
            self::$notices[] = 'AAuth Weibo provider could not be registered.';
        }
    }

    public static function renderNotices(): void
    {
        if (self::$notices === [] || (function_exists('current_user_can') && ! current_user_can('manage_options'))) {
            return;
        }

        foreach (self::$notices as $notice) {
            echo '<div class="notice notice-error"><p>' . esc_html($notice) . '</p></div>';
        }
    }

    /**
     * @return list<string>
     */
    public static function notices(): array
    {
        return self::$notices;
    }
}

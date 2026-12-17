<?php
declare(strict_types=1);

namespace App\Service\Swim;

use Cake\ORM\TableRegistry;

/**
 * The swim services this build knows how to talk to, and which of them are turned on.
 *
 * Registration is code — a service exists because a class implements it. Whether it is
 * *used* is configuration, held in site_settings so an admin can switch a service off
 * without a deploy: `swim.<identifier>.enabled`, plus `swim.member_fetch_enabled` for
 * the members' own "fetch my times" widget.
 *
 * Both default to on, so a build with no settings rows behaves as it did before the
 * switches existed.
 */
class SwimServiceRegistry
{
    public const SETTING_MEMBER_FETCH = 'swim.member_fetch_enabled';

    /** @var SwimServiceInterface[] */
    private static array $services = [];

    /** Settings memo, so a request that asks repeatedly still reads once. */
    private static ?array $settings = null;

    public static function register(SwimServiceInterface $service): void
    {
        self::$services[$service->getIdentifier()] = $service;
    }

    /**
     * A registered service, whether or not it is enabled.
     *
     * Prefer getEnabled() on anything that will make a request; this stays for the
     * admin screens, which have to be able to describe a service they just switched off.
     */
    public static function get(string $identifier): ?SwimServiceInterface
    {
        return self::$services[$identifier] ?? null;
    }

    /** The service, or null when it is not registered or has been switched off. */
    public static function getEnabled(string $identifier): ?SwimServiceInterface
    {
        return self::isEnabled($identifier) ? self::get($identifier) : null;
    }

    /**
     * Every registered service, enabled or not.
     *
     * @return SwimServiceInterface[]
     */
    public static function all(): array
    {
        return self::$services;
    }

    /**
     * Only the services an admin has left switched on.
     *
     * @return SwimServiceInterface[]
     */
    public static function enabled(): array
    {
        return array_filter(
            self::$services,
            fn(SwimServiceInterface $s) => self::isEnabled($s->getIdentifier())
        );
    }

    public static function isEnabled(string $identifier): bool
    {
        if (!isset(self::$services[$identifier])) {
            return false;
        }

        return self::settingIsOn(self::settingKey($identifier));
    }

    /** Whether members may fetch their own times from their profile. */
    public static function memberFetchEnabled(): bool
    {
        return self::settingIsOn(self::SETTING_MEMBER_FETCH);
    }

    public static function settingKey(string $identifier): string
    {
        return sprintf('swim.%s.enabled', $identifier);
    }

    /** Drops the memo so a save is visible without waiting for the next request. */
    public static function forgetSettings(): void
    {
        self::$settings = null;
    }

    /** Runs with every request; a service registered already stays, which is how a test puts one in. */
    public static function bootstrap(): void
    {
        self::$services['mso'] ??= new MsoService();
    }

    /**
     * A setting is on unless it is explicitly off.
     *
     * Absent means on: these switches were added to an integration already in use, and
     * defaulting them off would silently disable it on deploy. An unreadable settings
     * table — during setup, or before migrations have run — is treated the same way,
     * because failing closed there would break the screens used to fix it.
     */
    private static function settingIsOn(string $key): bool
    {
        if (self::$settings === null) {
            try {
                self::$settings = TableRegistry::getTableLocator()
                    ->get('SiteSettings')
                    ->findAsKeyValue();
            } catch (\Throwable) {
                self::$settings = [];
            }
        }

        $value = self::$settings[$key] ?? null;
        if ($value === null || $value === '') {
            return true;
        }

        return !in_array(strtolower((string)$value), ['0', 'false', 'off', 'no'], true);
    }
}

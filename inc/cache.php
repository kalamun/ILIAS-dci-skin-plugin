<?php

use ILIAS\Cache\Container\Request;
use ILIAS\Refinery\Custom\Transformation;

/**
 * Store and retrieve precomputed data from ILIAS's global cache service ($DIC->globalCache()),
 * so cache hits are served in-memory/APCu instead of a SQL round trip.
 *
 * isForced() is true so this container works even if the admin never added "dci_skin" to the
 * cache service's activated-containers allowlist; the dci_cache_enabled plugin setting (toggled
 * from the DciSkin config screen) is the single on/off switch callers are expected to use.
 */
class dciSkin_cache implements Request
{
    private const CONTAINER_KEY               = 'dci_skin';
    private const CACHE_INVALID_RETURN_VALUE  = "cache-null-return";
    /* most cached entries embed per-user learning-progress/completion data, so keep this short */
    private const DEFAULT_TTL                 = 900; // 15 minutes

    private static ?self $instance = null;

    private $cache         = null;
    private $user          = false;
    private bool $cache_enabled = false;
    private array $force_refresh = [];

    public function getContainerKey(): string
    {
        return self::CONTAINER_KEY;
    }

    public function isForced(): bool
    {
        return true;
    }

    private static function instance(): self
    {
        if (self::$instance === null) {
            global $DIC;
            $self = new self();
            try {
                $self->user          = $DIC->user();
                $self->cache         = $DIC->globalCache()->get($self);
                $self->cache_enabled = filter_var($DIC['ilias']->getSetting("dci_cache_enabled"), FILTER_VALIDATE_BOOLEAN);
            } catch (\Throwable $e) {
                error_log('[DciSkin] cache init failed: ' . $e->getMessage());
                $self->cache_enabled = false;
            }
            self::$instance = $self;
        }

        return self::$instance;
    }

    public static function purgeCache(): bool
    {
        $self = self::instance();

        try {
            $self->cache->flush();
            return true;
        } catch (\Throwable $e) {
            error_log('[DciSkin] cache::purgeCache() failed: ' . $e->getMessage());
            return false;
        }
    }

    private function get_user_id($user_id = false)
    {
        if ($user_id === false) {
            return $this->user ? $this->user->getId() : 0;
        }
        return $user_id;
    }

    private function build_key($type, $object_id, $user_id): string
    {
        return sha1($type . '|' . $object_id . '|' . $this->get_user_id($user_id));
    }

    /* main function to trigger caching on specific scenarios */
    public static function on_loading_page()
    {
        $self = self::instance();

        if (empty($self->cache_enabled)) {
            return;
        }

        /* after having closed the course modal */
        if (! empty($_GET['reloadCard'])) {
            $self->force_refresh = [
                'dciSkin_tabs::getCourseTabs'  => true,
                'dciSkin_tabs::getCardsOnPage' => true,
            ];
        }
    }

    /* main function to trigger caching on once everything has already been processed */
    public static function after_loading_page()
    {
        /* before adding a user to a course */
        if (strtolower($_GET['cmdClass'] ?? '') == 'ilrepositorysearchgui'
            && ($_GET['cmd'] ?? '') == 'post'
            && ($_GET['baseClass'] ?? '') == 'ilrepositorygui'
            && ! empty($_POST['user_login'])
            && ! empty($_POST['user_type'])
        ) {

        }
    }

    /**
     * @param int|null $ttl seconds before this entry expires; defaults to DEFAULT_TTL
     */
    public static function add($type, $value, $object_id = 0, $user_id = false, $ttl = null): bool
    {
        $self = self::instance();

        if (empty($self->cache_enabled)) {
            return false;
        }

        if (isset($self->force_refresh[$type])) {
            unset($self->force_refresh[$type]);
        }

        try {
            $self->cache->set($self->build_key($type, $object_id, $user_id), $value, $ttl ?? self::DEFAULT_TTL);
            return true;
        } catch (\Throwable $e) {
            error_log('[DciSkin] cache::add() failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function get($type, $object_id = 0, $user_id = false)
    {
        $self = self::instance();

        if (empty($self->cache_enabled)) {
            return self::CACHE_INVALID_RETURN_VALUE;
        }

        if (isset($self->force_refresh[$type])) {
            unset($self->force_refresh[$type]);
            return self::CACHE_INVALID_RETURN_VALUE;
        }

        try {
            $key = $self->build_key($type, $object_id, $user_id);
            if (! $self->cache->has($key)) {
                return self::CACHE_INVALID_RETURN_VALUE;
            }

            $value = $self->cache->get($key, new Transformation(fn($data) => $data));
        } catch (\Throwable $e) {
            error_log('[DciSkin] cache::get() failed: ' . $e->getMessage());
            return self::CACHE_INVALID_RETURN_VALUE;
        }

        return $value ?? self::CACHE_INVALID_RETURN_VALUE;
    }

    public static function is_valid($value)
    {
        return $value !== self::CACHE_INVALID_RETURN_VALUE;
    }

}

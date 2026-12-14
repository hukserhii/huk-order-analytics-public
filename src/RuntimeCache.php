<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

final class RuntimeCache
{
    public static function releaseOrderReads(): void
    {
        global $wp_object_cache;
        // Never invalidate Redis/Memcached, a drop-in, or an unknown implementation.
        if (wp_using_ext_object_cache() || !is_object($wp_object_cache)
            || get_class($wp_object_cache) !== 'WP_Object_Cache'
            || !wp_cache_supports('flush_group')) { return; }
        $implementation = new \ReflectionClass($wp_object_cache);
        $expected = realpath(ABSPATH . WPINC . '/class-wp-object-cache.php');
        if ($expected === false || realpath((string) $implementation->getFileName()) !== $expected) { return; }
        // The verified core backend stores these groups only in this PHP request.
        // Other runtime groups (options, users, translations) remain intact.
        foreach (['orders', 'posts', 'post_meta'] as $group) {
            $wp_object_cache->flush_group($group);
        }
    }
}

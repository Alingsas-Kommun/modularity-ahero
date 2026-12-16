<?php

namespace AlingsasHero\Helper;

use ComponentLibrary\Integrations\Image\Image as ImageContract;
use ComponentLibrary\Integrations\Image\ImageInterface;
use Modularity\Integrations\Component\ImageResolver;

/**
 * Resolves the hero image through Municipio's image contract (Component Library
 * + Modularity ImageResolver). Every size goes through ImageConvert, so the
 * files are served as WebP in exactly the sizes the contract asks for.
 *
 * We render the <img> ourselves (the @image component forces loading="lazy"),
 * but build URLs, srcset and the head preload from the same contract so the
 * preload matches the rendered image and is not downloaded twice.
 */
class HeroImage
{
    /** Widest size requested. Gives srcset widths 425, 768, 1024 and 1440. */
    public const WIDTH = 1440;

    /** The image fills the viewport on narrow screens and half of it otherwise. */
    public const SIZES = '(max-width: 1100px) 100vw, 50vw';

    /** Default WebP quality for the hero image (Municipio's site-wide default is 90). */
    public const QUALITY = 60;

    /** Default max source file size (bytes) for the hero. Municipio's default is 5 MB, too low for large PNG heroes. */
    public const MAX_SOURCE_FILE_SIZE = 20 * 1024 * 1024;

    /**
     * Run a callback with the hero's image quality and source size limit applied to ImageConvert.
     * Conversion happens when the contract's URLs are resolved, so URLs and
     * srcset must be resolved inside the callback. Scoped, so other images on
     * the site keep Municipio's default.
     *
     * @template T
     * @param callable():T $callback
     * @return T
     */
    public static function withQuality(callable $callback)
    {
        $quality = (int) apply_filters('AlingsasHero/ImageQuality', self::QUALITY);
        $override = static fn() => max(1, min(100, $quality));

        $maxSize = (int) apply_filters('AlingsasHero/MaxSourceFileSize', self::MAX_SOURCE_FILE_SIZE);
        $sizeOverride = static fn($current) => max((int) $current, $maxSize);

        add_filter('Municipio/ImageConvert/IntermidiateImageQuality', $override, 99);
        add_filter('Municipio/ImageConvert/MaxSourceFileSize', $sizeOverride, 99);

        try {
            return $callback();
        } finally {
            remove_filter('Municipio/ImageConvert/IntermidiateImageQuality', $override, 99);
            remove_filter('Municipio/ImageConvert/MaxSourceFileSize', $sizeOverride, 99);
        }
    }

    /**
     * Resolve src and srcset for the hero image, converting at hero quality.
     *
     * @return array{src:string,srcset:string}|null
     */
    public static function resolve(int $id): ?array
    {
        $image = self::contract($id);
        if (!$image) {
            return null;
        }

        return self::withQuality(static function () use ($image) {
            $src = $image->getUrl();

            return is_string($src) && $src !== ''
                ? ['src' => $src, 'srcset' => (string) $image->getSrcSet()]
                : null;
        });
    }

    /**
     * Pick the attachment id from an ACF image array. Modularity's camelCase()
     * may have rewritten the keys (ID -> iD).
     *
     * @param mixed $image
     */
    public static function idFromField($image): int
    {
        if (!is_array($image)) {
            return 0;
        }

        return (int) ($image['ID'] ?? $image['iD'] ?? $image['id'] ?? 0);
    }

    /**
     * Intrinsic size to put on the <img> as width/height, so the browser can
     * reserve the right box (aspect ratio) before the image has loaded. CSS
     * still controls the rendered size (width/height 100% + object-fit).
     *
     * Width is the widest size the srcset asks for (WIDTH), never wider than the
     * source file; height follows the source file's aspect ratio.
     *
     * @return array{width:int,height:int}|null Null when the source size is unknown.
     */
    public static function dimensions(int $id): ?array
    {
        if ($id <= 0 || !function_exists('wp_get_attachment_metadata')) {
            return null;
        }

        $meta = wp_get_attachment_metadata($id);
        $sourceWidth = is_array($meta) ? (int) ($meta['width'] ?? 0) : 0;
        $sourceHeight = is_array($meta) ? (int) ($meta['height'] ?? 0) : 0;

        if ($sourceWidth <= 0 || $sourceHeight <= 0) {
            return null;
        }

        $width = min(self::WIDTH, $sourceWidth);

        return [
            'width' => $width,
            'height' => (int) round($width * $sourceHeight / $sourceWidth),
        ];
    }

    /**
     * @return ImageInterface|null Null when the parent site's contract classes are missing.
     */
    public static function contract(int $id): ?ImageInterface
    {
        if ($id <= 0 || !class_exists(ImageContract::class) || !class_exists(ImageResolver::class)) {
            return null;
        }

        try {
            return ImageContract::factory($id, [self::WIDTH, false], new ImageResolver());
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Attributes for <link rel="preload" as="image">, or null when unavailable.
     *
     * @return array<string,string>|null
     */
    public static function preloadAttributes(int $id): ?array
    {
        $resolved = self::resolve($id);
        $href = $resolved['src'] ?? '';

        if ($href === '') {
            return null;
        }

        return array_filter([
            'href' => $href,
            'imagesrcset' => $resolved['srcset'],
            'imagesizes' => self::SIZES,
            'fetchpriority' => 'high',
        ], static fn($value): bool => $value !== '');
    }
}

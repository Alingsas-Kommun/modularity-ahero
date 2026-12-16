<?php

namespace AlingsasHero\Module;

use AlingsasHero\Helper\CacheBust;
use AlingsasHero\Helper\HeroImage;

/**
 * Class alingsashero
 * @package alingsashero\Module
 */
class alingsashero extends \Modularity\Module
{
	public $slug = 'alingsashero';
	public $supports = array();

	/**
	 * Base id of the search input. Typesense quick search binds to
	 * `#input_a-hero__search-form--field`, so the first hero on a page keeps it.
	 */
	private const SEARCH_FIELD_ID = 'a-hero__search-form--field';

	/**
	 * Number of hero search fields rendered during this request (widgets and blocks).
	 */
	private static int $searchFieldCount = 0;

	/**
	 * Id for the next rendered search input. Called from the view so it counts
	 * heroes actually rendered, not module instances that were only constructed.
	 *
	 * @return string
	 */
	public static function nextSearchFieldId(): string
	{
		self::$searchFieldCount++;

		return self::$searchFieldCount === 1
			? self::SEARCH_FIELD_ID
			: self::SEARCH_FIELD_ID . '-' . self::$searchFieldCount;
	}

	/**
	 * Number of hero images rendered during this request.
	 */
	private static int $imageCount = 0;

	/**
	 * Render the hero image as a real <img>, so the browser can discover it early
	 * and prioritise it (a CSS background-image can't be preloaded by the scanner).
	 * The first hero on the page is the likely LCP element: eager + high priority.
	 * Any further heroes are lazy.
	 *
	 * @param mixed $image ACF image field value (array)
	 * @return string
	 */
	public static function renderImage($image): string
	{
		if (!is_array($image)) {
			return '';
		}

		self::$imageCount++;
		$isFirst = self::$imageCount === 1;

		$attr = [
			'class' => 'a-hero__img',
			'alt' => '',
			'sizes' => '(max-width: 1100px) 100vw, 50vw',
			'loading' => $isFirst ? 'eager' : 'lazy',
			'decoding' => $isFirst ? 'sync' : 'async',
		];

		if ($isFirst) {
			$attr['fetchpriority'] = 'high';
		}

		$id = HeroImage::idFromField($image);

		// Preferred: Municipio's image contract (ImageConvert, WebP, srcset).
		$resolved = HeroImage::resolve($id);

		if ($resolved) {
			$attr['src'] = $resolved['src'];
			if ($resolved['srcset'] !== '') {
				$attr['srcset'] = $resolved['srcset'];
			}
			$attr['sizes'] = HeroImage::SIZES;

			$dimensions = HeroImage::dimensions($id);
			if ($dimensions) {
				$attr['width'] = $dimensions['width'];
				$attr['height'] = $dimensions['height'];
			}

			return self::buildImgTag($attr);
		}

		// Fallback when the parent site's contract classes are unavailable.
		if ($id > 0) {
			$html = wp_get_attachment_image($id, 'large', false, $attr);
			if ($html) {
				return $html;
			}
		}

		$url = $image['sizes']['large'] ?? ($image['url'] ?? '');
		if (!$url) {
			return '';
		}

		$attr['src'] = $url;
		if (!empty($image['sizes']['large-width']) && !empty($image['sizes']['large-height'])) {
			$attr['width'] = (int) $image['sizes']['large-width'];
			$attr['height'] = (int) $image['sizes']['large-height'];
		}

		return self::buildImgTag($attr);
	}

	/**
	 * @param array<string,mixed> $attr
	 */
	private static function buildImgTag(array $attr): string
	{
		$out = '';
		foreach ($attr as $k => $v) {
			$out .= ' ' . $k . '="' . esc_attr((string) $v) . '"';
		}

		return '<img' . $out . '>';
	}

	public function init()
	{
		$this->nameSingular = __("(A) Hero", 'modularity-alingsashero');
		$this->namePlural   = __("(A) Hero", 'modularity-alingsashero');
		$this->description  = __("An interactive hero component for Modularity", 'modularity-alingsashero');
	}

	/**
	 * Data array
	 * @return array $data
	 */
	public function data(): array
	{
		$data = array();

		// getFields() reads the module post's fields as a widget and the block's data as a block.
		$data = array_merge($data, (array) \Modularity\Helper\FormatObject::camelCase(
			$this->getFields()
		));

		$data['search'] = __('Search', 'modularity-alingsashero');

		$count = isset($data['numberOfRecommendations']) ? max(0, min(7, (int) $data['numberOfRecommendations'])) : 0;
		$data['numberOfRecommendations'] = $count;
		$data['rekAiEnabled'] = false;
		$data['rekAiContainerId'] = '';

		if ($count > 0 && (bool) get_field('rekai_enable', 'options') && get_field('rekai_script_url', 'options')) {
			$data['rekAiEnabled'] = true;
			$data['rekAiContainerId'] = 'hero-rek-' . md5(uniqid((string) mt_rand(), true));
		}

		$excludeTree = isset($data['excludetree']) && is_array($data['excludetree']) ? $data['excludetree'] : [];
		$excludeTreeCustomLinks = isset($data['excludetreeCustomLinks']) && is_string($data['excludetreeCustomLinks']) ? $data['excludetreeCustomLinks'] : '';

		$data['rekAiExcludetree'] = $this->createExcludeTree($excludeTree, $excludeTreeCustomLinks);

		return $data;
	}

	/**
	 * Blade Template
	 * @return string
	 */
	public function template(): string
	{
		return "alingsashero.blade.php";
	}

	/**
	 * Style - Register & adding css
	 * @return void
	 */
	public function style()
	{
		$href = CacheBust::distUrl('css/modularity-alingsashero.css');

		if ($href === false) {
			return;
		}

		wp_register_style(
			'modularity-alingsashero',
			$href,
			null,
			'1.0.0'
		);

		wp_enqueue_style('modularity-alingsashero');
	}

	/**
	 * Script - Register & adding scripts
	 * @return void
	 */
	public function script()
	{
		// Uncomment to use JS
		/* wp_register_script(
			'modularity-alingsashero',
			ALINGAS_HERO_URL . '/dist/' . CacheBust::name('js/modularity-alingsashero.js'),
			null,
			'1.0.0'
		);

		wp_enqueue_script('modularity-alingsashero'); */
	}

	public function createExcludeTree(array $excludeTree, string $excludeTreeCustomLinks): string
	{
		$tree = [];

		foreach ($excludeTree as $postId) {
			$permalink = str_replace(home_url(), '', get_permalink($postId));
			if ($permalink) {
				$tree[] = $permalink;
			}
		}

		$excludeTreeCustomLinks = str_replace(["\r\n", "\r"], "\n", $excludeTreeCustomLinks);
		$excludeTreeCustomLinks = array_map('trim', explode("\n", $excludeTreeCustomLinks));
		foreach ($excludeTreeCustomLinks as $link) {
			if (!empty($link)) {
				$permalink = str_replace(home_url(), '', esc_url($link));
				if ($permalink) {
					$tree[] = $permalink;
				}
			}
		}

		return implode(',', $tree);
	}

	/**
	 * Convert an array of post objects to a comma-separated string of permalinks.
	 * Remove domain from the permalinks to avoid CORS issues with RekAI when using absolute URLs.
	 *
	 * @param array $posts Array of WP_Post objects
	 * @return string Comma-separated post permalinks
	 */
	public function convertPostsToString(array $posts): string
	{
		return implode(',', array_map(fn($post) => str_replace(home_url(), '', get_permalink($post)), $posts));
	}

	/**
	 * Available "magic" methods for modules:
	 * init()            What to do on initialization
	 * data()            Use to send data to view (return array)
	 * style()           Enqueue style only when module is used on page
	 * script            Enqueue script only when module is used on page
	 * adminEnqueue()    Enqueue scripts for the module edit/add page in admin
	 * template()        Return the view template (blade) the module should use when displayed
	 */
}

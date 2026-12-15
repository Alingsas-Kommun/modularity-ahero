<?php

namespace AlingsasHero;

class App
{
    public function __construct()
    {

        //Init subset
        new Admin\Settings();

        //Register module
        add_action('init', array($this, 'registerModule'));

        // Preload the hero image (Municipio only does this for mod-hero / mod-slider)
        add_action('wp_head', array($this, 'preloadHeroImage'), 1);

        // Add view paths
        add_filter('Municipio/blade/view_paths', array($this, 'addViewPaths'), 1, 1);
    }

    /**
     * Register the module
     * @return void
     */
    public function registerModule()
    {
        if (function_exists('modularity_register_module')) {
            modularity_register_module(
                ALINGAS_HERO_MODULE_PATH,
                'alingsashero'
            );
        }
    }

    /**
     * Add searchable blade template paths
     * @param array  $array Template paths
     * @return array        Modified template paths
     */
    public function addViewPaths($array)
    {
        // If child theme is active, insert plugin view path after child views path.
        if (is_child_theme()) {
            array_splice($array, 2, 0, array(ALINGAS_HERO_VIEW_PATH));
        } else {
            // Add view path first in the list if child theme is not active.
            array_unshift($array, ALINGAS_HERO_VIEW_PATH);
        }

        return $array;
    }

    /**
     * Preload the hero image when our hero is the first visible module in the
     * hero area. Municipio preloads the first eligible mod-hero / mod-slider
     * itself, so if one of those comes first we leave it alone.
     * @return void
     */
    public function preloadHeroImage()
    {
        if (!class_exists('\\Modularity\\App') || !is_object(\Modularity\App::$display)) {
            return;
        }

        $modules = \Modularity\App::$display->modules['slider-area']['modules'] ?? [];

        foreach ((array) $modules as $module) {
            if (!is_object($module) || ($module->hidden ?? false) === true || ($module->hidden ?? false) === 'true') {
                continue;
            }

            if (($module->post_type ?? '') !== 'mod-alingsashero') {
                return;
            }

            $attributes = Helper\HeroImage::preloadAttributes(
                Helper\HeroImage::idFromField(get_field('a_hero_image', (int) $module->ID))
            );

            if (!$attributes) {
                return;
            }

            $html = '';
            foreach ($attributes as $name => $value) {
                $html .= ' ' . $name . '="' . esc_attr($value) . '"';
            }

            echo '<link rel="preload" as="image"' . $html . '>' . "\n";
            return;
        }
    }
}

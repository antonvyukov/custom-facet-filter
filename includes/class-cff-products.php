<?php
defined('ABSPATH') || exit;

class CFF_Products {

    public function __construct() {
        add_action('init', [$this, 'register_product_type'], 5);
        add_action('acf/init', [$this, 'register_product_fields']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_filter_script']);
    }

    public function register_product_type(): void {
        if (!post_type_exists('product')) {
            register_post_type('product', [
                'labels' => [
                    'name' => 'Товары',
                    'singular_name' => 'Товар',
                    'add_new_item' => 'Добавить товар',
                    'edit_item' => 'Редактировать товар',
                ],
                'public' => true,
                'show_in_rest' => true,
                'has_archive' => true,
                'rewrite' => ['slug' => 'products'],
                'supports' => ['title', 'editor', 'excerpt', 'thumbnail'],
                'menu_icon' => 'dashicons-cart',
            ]);
        }

        if (!taxonomy_exists('product_cat')) {
            register_taxonomy('product_cat', 'product', [
                'labels' => ['name' => 'Категории товаров', 'singular_name' => 'Категория товара'],
                'public' => true,
                'show_in_rest' => true,
                'hierarchical' => true,
                'rewrite' => ['slug' => 'product-category'],
            ]);
        }
    }

    public function register_product_fields(): void {
        if (!function_exists('acf_add_local_field_group')) {
            return;
        }

        acf_add_local_field_group([
            'key' => 'group_cff_product',
            'title' => 'Поля товара',
            'fields' => [[
                'key' => 'field_cff_product_price',
                'label' => 'Цена',
                'name' => 'price',
                'type' => 'number',
                'min' => 0,
                'step' => '0.01',
                'append' => '₽',
                'required' => 1,
            ]],
            'location' => [[[
                'param' => 'post_type',
                'operator' => '==',
                'value' => 'product',
            ]]],
            'position' => 'normal',
            'style' => 'default',
            'active' => true,
            'show_in_rest' => true,
        ]);
    }

    public function enqueue_filter_script(): void {
        wp_enqueue_script('cff-filter', CFF_PLUGIN_URL . 'assets/cff-filter.js', [], (string) filemtime(CFF_PLUGIN_DIR . 'assets/cff-filter.js'), true);
        wp_localize_script('cff-filter', 'cffFilter', [
            'filterUrl' => rest_url(CFF_REST_API::REST_NAMESPACE . CFF_REST_API::REST_ROUTE),
            'renderUrl' => rest_url(CFF_REST_API::REST_NAMESPACE . '/render'),
            'facets' => array_map(static fn($slug) => strtolower(str_replace('-', '_', $slug)), array_keys(cff()->settings->get_facets())),
            'rangeFacets' => array_map(static fn($slug) => strtolower(str_replace('-', '_', $slug)), array_keys(array_filter(cff()->settings->get_facets(), static fn($facet) => ($facet['ui_type'] ?? '') === 'slider'))),
            'facetNames' => array_combine(array_keys(cff()->settings->get_facets()), array_map(static fn($slug) => strtolower(str_replace('-', '_', $slug)), array_keys(cff()->settings->get_facets()))),
        ]);
    }
}

<?php
/**
 * LH Streaming Theme Functions
 * 
 * @package LH_Streaming
 * @author IMH Group, Inc.
 * @copyright 2024 IMH Group, Inc.
 */

// Load Plugin Installer
require_once get_stylesheet_directory() . '/includes/class-lh-plugin-installer.php';

// Install bundled plugin on theme activation
add_action('after_switch_theme', ['LH_Plugin_Installer', 'maybe_install_plugin']);

// Show notice if plugin is missing
add_action('admin_notices', ['LH_Plugin_Installer', 'admin_notice_plugin_missing']);

// Enqueue parent and child theme styles
add_action('wp_enqueue_scripts', function() {
    wp_enqueue_style('twentytwentyfive-style', get_template_directory_uri() . '/style.css');
    wp_enqueue_style('lh-streaming-style', get_stylesheet_uri(), ['twentytwentyfive-style']);
});

// Set homepage to show Netflix-style catalog
add_action('template_redirect', function() {
    if (is_front_page() && !is_page()) {
        // Redirect to catalog or show Netflix UI
    }
});

// Add theme support
add_action('after_setup_theme', function() {
    add_theme_support('post-thumbnails');
    add_theme_support('title-tag');
    add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption']);
});

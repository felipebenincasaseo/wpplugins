<?php
/**
 * Critical CSS Cache - Uninstall
 * 
 * Executado quando o plugin é desinstalado
 */

// Se não for chamado pelo WordPress, sair
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Remover opções
delete_option('ccc_settings');

// Remover transients
global $wpdb;
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ccc_%'");
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_ccc_%'");

// Remover scheduled events
wp_clear_scheduled_hook('ccc_cleanup_cache');

// Remover diretório de cache
$cache_dir = WP_CONTENT_DIR . '/cache/critical-css/';

if (is_dir($cache_dir)) {
    // Função recursiva para remover diretório
    function ccc_remove_directory($dir) {
        if (is_dir($dir)) {
            $objects = scandir($dir);
            foreach ($objects as $object) {
                if ($object != "." && $object != "..") {
                    if (is_dir($dir . DIRECTORY_SEPARATOR . $object)) {
                        ccc_remove_directory($dir . DIRECTORY_SEPARATOR . $object);
                    } else {
                        unlink($dir . DIRECTORY_SEPARATOR . $object);
                    }
                }
            }
            rmdir($dir);
        }
    }
    
    ccc_remove_directory($cache_dir);
}

// Limpar cache de rewrite rules
flush_rewrite_rules();

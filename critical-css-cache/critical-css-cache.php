<?php
/**
 * Plugin Name: Critical CSS Cache
 * Plugin URI: https://github.com/felipebenincasaseo/wpplugins
 * Description: Gera e cacheia CSS crítico (above-the-fold) para melhorar a performance do site
 * Version: 1.0.1
 * Author: Felipe Benincasa
 * Author URI: https://performa.tech
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: critical-css-cache
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('CCC_VERSION', '1.0.0');
define('CCC_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CCC_PLUGIN_URL', plugin_dir_url(__FILE__));
define('CCC_CACHE_DIR', WP_CONTENT_DIR . '/cache/critical-css/');

// Autoloader
spl_autoload_register(function ($class) {
    $prefix = 'CriticalCSSCache\\';
    $base_dir = CCC_PLUGIN_DIR . 'includes/';
    
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    
    $relative_class = substr($class, $len);
    $file = $base_dir . 'class-' . strtolower(str_replace('\\', '-', $relative_class)) . '.php';
    
    if (file_exists($file)) {
        require $file;
    }
});

// Inicialização
class Critical_CSS_Cache {
    
    private static $instance = null;
    private $generator;
    private $cache;
    private $admin;
    
    public static function instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->init_hooks();
    }
    
    private function init_hooks() {
        register_activation_hook(__FILE__, [$this, 'activate']);
        register_deactivation_hook(__FILE__, [$this, 'deactivate']);
        
        add_action('plugins_loaded', [$this, 'load_dependencies']);
        add_action('init', [$this, 'init']);
    }
    
    public function activate() {
        // Criar diretório de cache
        if (!file_exists(CCC_CACHE_DIR)) {
            wp_mkdir_p(CCC_CACHE_DIR);
        }
        
        // Criar arquivo .htaccess para proteção
        $htaccess = CCC_CACHE_DIR . '.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "Deny from all\n");
        }
        
        // Opções padrão
        $defaults = [
            'enabled' => true,
            // Desktop viewport
            'viewport_width' => 1300,
            'viewport_height' => 900,
            // Mobile viewport
            'mobile_enabled' => true,
            'mobile_viewport_width' => 375,
            'mobile_viewport_height' => 812,
            'mobile_breakpoint' => 768, // Breakpoint para considerar mobile
            // Cache
            'cache_ttl' => 86400 * 7, // 7 dias
            'exclude_urls' => [],
            'exclude_selectors' => [],
            'include_selectors' => [],
            'async_css' => true,
            'preload_css' => true,
            'minify' => true,
            'post_types' => ['post', 'page'],
            'generation_method' => 'php', // php ou external
            'external_api_url' => '',
            'external_api_key' => '',
        ];
        
        add_option('ccc_settings', $defaults);
        
        // Agendar limpeza de cache
        if (!wp_next_scheduled('ccc_cleanup_cache')) {
            wp_schedule_event(time(), 'daily', 'ccc_cleanup_cache');
        }
        
        flush_rewrite_rules();
    }
    
    public function deactivate() {
        wp_clear_scheduled_hook('ccc_cleanup_cache');
        flush_rewrite_rules();
    }
    
    public function load_dependencies() {
        require_once CCC_PLUGIN_DIR . 'includes/class-cache-manager.php';
        require_once CCC_PLUGIN_DIR . 'includes/class-css-generator.php';
        require_once CCC_PLUGIN_DIR . 'includes/class-css-extractor.php';
        require_once CCC_PLUGIN_DIR . 'includes/class-frontend.php';
        
        if (is_admin()) {
            require_once CCC_PLUGIN_DIR . 'includes/class-admin.php';
        }
    }
    
    public function init() {
        $this->cache = new CCC_Cache_Manager();
        $this->generator = new CCC_CSS_Generator($this->cache);
        
        // Frontend
        if (!is_admin()) {
            new CCC_Frontend($this->cache, $this->generator);
        }
        
        // Admin
        if (is_admin()) {
            $this->admin = new CCC_Admin($this->cache, $this->generator);
        }
        
        // Cleanup hook
        add_action('ccc_cleanup_cache', [$this->cache, 'cleanup_expired']);
        
        // Limpar cache quando posts são atualizados
        add_action('save_post', [$this, 'clear_post_cache'], 10, 2);
        add_action('switch_theme', [$this->cache, 'clear_all']);
        add_action('customize_save_after', [$this->cache, 'clear_all']);
        
        // AJAX endpoints
        add_action('wp_ajax_ccc_generate_critical', [$this, 'ajax_generate_critical']);
        add_action('wp_ajax_ccc_clear_cache', [$this, 'ajax_clear_cache']);
        add_action('wp_ajax_ccc_get_stats', [$this, 'ajax_get_stats']);
    }
    
    public function clear_post_cache($post_id, $post) {
        if (wp_is_post_revision($post_id)) {
            return;
        }
        
        $settings = get_option('ccc_settings');
        if (!in_array($post->post_type, $settings['post_types'])) {
            return;
        }
        
        $url = get_permalink($post_id);
        $this->cache->delete($url);
    }
    
    public function ajax_generate_critical() {
        check_ajax_referer('ccc_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permissão negada']);
        }
        
        $url = isset($_POST['url']) ? esc_url_raw($_POST['url']) : '';
        $device = isset($_POST['device']) ? sanitize_text_field($_POST['device']) : 'both';
        
        if (empty($url)) {
            wp_send_json_error(['message' => 'URL inválida']);
        }
        
        $results = [];
        
        if ($device === 'both') {
            // Gerar para ambos dispositivos
            $desktop_result = $this->generator->generate($url, true, 'desktop');
            $mobile_result = $this->generator->generate($url, true, 'mobile');
            
            $results['desktop'] = [
                'success' => !is_wp_error($desktop_result),
                'size' => !is_wp_error($desktop_result) ? strlen($desktop_result) : 0,
                'message' => is_wp_error($desktop_result) ? $desktop_result->get_error_message() : 'OK',
            ];
            
            $results['mobile'] = [
                'success' => !is_wp_error($mobile_result),
                'size' => !is_wp_error($mobile_result) ? strlen($mobile_result) : 0,
                'message' => is_wp_error($mobile_result) ? $mobile_result->get_error_message() : 'OK',
            ];
            
            if ($results['desktop']['success'] || $results['mobile']['success']) {
                wp_send_json_success([
                    'message' => 'CSS crítico gerado com sucesso',
                    'results' => $results,
                    'total_size' => $results['desktop']['size'] + $results['mobile']['size'],
                ]);
            } else {
                wp_send_json_error([
                    'message' => 'Erro ao gerar CSS',
                    'results' => $results,
                ]);
            }
        } else {
            // Gerar apenas para o dispositivo especificado
            $result = $this->generator->generate($url, true, $device);
            
            if (is_wp_error($result)) {
                wp_send_json_error(['message' => $result->get_error_message()]);
            }
            
            wp_send_json_success([
                'message' => 'CSS crítico gerado com sucesso',
                'device' => $device,
                'size' => strlen($result),
                'css_preview' => substr($result, 0, 500) . '...'
            ]);
        }
    }
    
    public function ajax_clear_cache() {
        check_ajax_referer('ccc_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permissão negada']);
        }
        
        $type = isset($_POST['type']) ? sanitize_text_field($_POST['type']) : 'all';
        $url = isset($_POST['url']) ? esc_url_raw($_POST['url']) : '';
        $device = isset($_POST['device']) ? sanitize_text_field($_POST['device']) : null;
        
        if ($type === 'single' && !empty($url)) {
            $this->cache->delete($url, $device);
        } else {
            $this->cache->clear_all();
        }
        
        wp_send_json_success(['message' => 'Cache limpo com sucesso']);
    }
    
    public function ajax_get_stats() {
        check_ajax_referer('ccc_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permissão negada']);
        }
        
        wp_send_json_success($this->cache->get_stats());
    }
    
    public function get_cache() {
        return $this->cache;
    }
    
    public function get_generator() {
        return $this->generator;
    }
}

// Inicializar plugin
function ccc_init() {
    return Critical_CSS_Cache::instance();
}

add_action('plugins_loaded', 'ccc_init', 0);

// Função helper para templates
function ccc_get_critical_css($url = null) {
    $plugin = ccc_init();
    if (is_null($url)) {
        global $wp;
        $url = home_url($wp->request);
    }
    return $plugin->get_cache()->get($url);
}

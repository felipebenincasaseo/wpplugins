<?php
/**
 * Frontend - Injeta CSS crítico nas páginas
 */

if (!defined('ABSPATH')) {
    exit;
}

class CCC_Frontend {
    
    private $cache;
    private $generator;
    private $settings;
    private $critical_css = null;
    private $deferred_styles = [];
    private $current_device = 'desktop';
    
    public function __construct($cache, $generator) {
        $this->cache = $cache;
        $this->generator = $generator;
        $this->settings = get_option('ccc_settings', []);
        
        // Não executar se desabilitado ou no admin
        if (empty($this->settings['enabled']) || is_admin()) {
            return;
        }
        
        // Não executar em bypass mode
        if (isset($_GET['ccc_bypass'])) {
            return;
        }
        
        // Detectar dispositivo
        $this->detect_device();
        
        $this->init_hooks();
    }
    
    /**
     * Detecta o tipo de dispositivo baseado no User-Agent e viewport
     */
    private function detect_device() {
        $breakpoint = $this->settings['mobile_breakpoint'] ?? 768;
        
        // Detecção via User-Agent
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
        
        $mobile_agents = [
            'Mobile', 'Android', 'iPhone', 'iPad', 'iPod', 'webOS', 
            'BlackBerry', 'IEMobile', 'Opera Mini', 'Opera Mobi'
        ];
        
        $is_mobile = false;
        foreach ($mobile_agents as $agent) {
            if (stripos($user_agent, $agent) !== false) {
                $is_mobile = true;
                break;
            }
        }
        
        // Tablets podem ser tratados como desktop ou mobile
        // iPad com iOS 13+ reporta como desktop por padrão
        if (stripos($user_agent, 'iPad') !== false) {
            $is_mobile = false; // Tratar iPad como desktop
        }
        
        // Verificar se mobile está habilitado
        if (!empty($this->settings['mobile_enabled']) && $is_mobile) {
            $this->current_device = 'mobile';
        } else {
            $this->current_device = 'desktop';
        }
        
        // Permitir override via query string (para debug)
        if (isset($_GET['ccc_device']) && in_array($_GET['ccc_device'], ['mobile', 'desktop'])) {
            $this->current_device = sanitize_text_field($_GET['ccc_device']);
        }
    }
    
    /**
     * Retorna o dispositivo atual detectado
     */
    public function get_current_device() {
        return $this->current_device;
    }
    
    private function init_hooks() {
        // Prioridade alta para capturar todos os estilos
        add_action('wp_head', [$this, 'inject_critical_css'], 1);
        
        // Processar estilos enfileirados
        add_action('wp_enqueue_scripts', [$this, 'capture_styles'], 9999);
        
        // Modificar output dos estilos
        add_filter('style_loader_tag', [$this, 'modify_style_tag'], 10, 4);
        
        // Adicionar preload para CSS crítico
        add_action('wp_head', [$this, 'add_preload_hints'], 2);
        
        // Script para carregar CSS de forma assíncrona
        add_action('wp_footer', [$this, 'add_async_loader'], 9999);
        
        // Gerar CSS crítico automaticamente se não existir
        add_action('wp_footer', [$this, 'maybe_generate_critical'], 1);
    }
    
    /**
     * Obtém a URL atual
     */
    private function get_current_url() {
        global $wp;
        $url = home_url($wp->request);
        
        // Limpar query strings desnecessárias
        $url = remove_query_arg(['ccc_bypass', 'utm_source', 'utm_medium', 'utm_campaign'], $url);
        
        return trailingslashit($url);
    }
    
    /**
     * Injeta CSS crítico no head
     */
    public function inject_critical_css() {
        $url = $this->get_current_url();
        $device = $this->current_device;
        
        // Tentar obter do cache para o dispositivo atual
        $critical_css = $this->cache->get($url, $device);
        
        if (!$critical_css) {
            // Tentar URL sem trailing slash
            $critical_css = $this->cache->get(untrailingslashit($url), $device);
        }
        
        // Fallback para desktop se mobile não disponível
        if (!$critical_css && $device === 'mobile') {
            $critical_css = $this->cache->get($url, 'desktop');
            if (!$critical_css) {
                $critical_css = $this->cache->get(untrailingslashit($url), 'desktop');
            }
        }
        
        if (!$critical_css) {
            return;
        }
        
        $this->critical_css = $critical_css;
        
        // Injetar CSS crítico inline
        echo "\n<!-- Critical CSS Cache - Start ({$device}) -->\n";
        echo "<style id=\"critical-css\" data-device=\"{$device}\">\n";
        echo $critical_css;
        echo "\n</style>\n";
        echo "<!-- Critical CSS Cache - End -->\n\n";
    }
    
    /**
     * Captura estilos enfileirados para processamento
     */
    public function capture_styles() {
        global $wp_styles;
        
        if (!$wp_styles instanceof WP_Styles) {
            return;
        }
        
        // Se temos CSS crítico, marcar estilos para defer
        if ($this->critical_css && !empty($this->settings['async_css'])) {
            foreach ($wp_styles->queue as $handle) {
                if (isset($wp_styles->registered[$handle])) {
                    $this->deferred_styles[$handle] = $wp_styles->registered[$handle]->src;
                }
            }
        }
    }
    
    /**
     * Modifica tags de estilo para carregamento assíncrono
     */
    public function modify_style_tag($tag, $handle, $href, $media) {
        // Se não temos CSS crítico ou async está desabilitado, não modificar
        if (!$this->critical_css || empty($this->settings['async_css'])) {
            return $tag;
        }
        
        // Não modificar CSS crítico ou inline
        if ($handle === 'critical-css' || strpos($tag, 'data-critical') !== false) {
            return $tag;
        }
        
        // Excluir alguns handles críticos
        $exclude_handles = ['admin-bar', 'dashicons', 'wp-block-library'];
        if (in_array($handle, $exclude_handles)) {
            return $tag;
        }
        
        // Converter para carregamento assíncrono
        // Usar técnica media="print" onload="this.media='all'"
        $async_tag = str_replace(
            "media='{$media}'",
            "media='print' onload=\"this.media='{$media}'\" data-async-css",
            $tag
        );
        
        // Fallback caso não tenha media attribute
        if ($async_tag === $tag) {
            $async_tag = str_replace(
                'rel=\'stylesheet\'',
                'rel=\'stylesheet\' media=\'print\' onload="this.media=\'all\'" data-async-css',
                $tag
            );
        }
        
        // Adicionar noscript fallback
        $noscript = '<noscript>' . $tag . '</noscript>';
        
        return $async_tag . "\n" . $noscript;
    }
    
    /**
     * Adiciona hints de preload para recursos críticos
     */
    public function add_preload_hints() {
        if (!$this->critical_css || empty($this->settings['preload_css'])) {
            return;
        }
        
        // Extrair URLs de fontes do CSS crítico para preload
        preg_match_all('/url\(["\']?([^)"\']+\.(woff2?|ttf|eot))["\']?\)/i', $this->critical_css, $fonts);
        
        if (!empty($fonts[1])) {
            $unique_fonts = array_unique($fonts[1]);
            $count = 0;
            
            foreach ($unique_fonts as $font_url) {
                if ($count >= 3) break; // Limitar preloads
                
                $type = 'font/woff2';
                if (strpos($font_url, '.woff2') !== false) {
                    $type = 'font/woff2';
                } elseif (strpos($font_url, '.woff') !== false) {
                    $type = 'font/woff';
                } elseif (strpos($font_url, '.ttf') !== false) {
                    $type = 'font/ttf';
                }
                
                echo '<link rel="preload" href="' . esc_url($font_url) . '" as="font" type="' . $type . '" crossorigin>' . "\n";
                $count++;
            }
        }
    }
    
    /**
     * Adiciona script para carregamento assíncrono de CSS
     */
    public function add_async_loader() {
        if (!$this->critical_css || empty($this->settings['async_css'])) {
            return;
        }
        
        ?>
        <script id="ccc-async-loader">
        (function() {
            // Fallback para browsers que não suportam onload em link
            var links = document.querySelectorAll('link[data-async-css]');
            if (links.length === 0) return;
            
            // Verificar se onload funcionou
            setTimeout(function() {
                links.forEach(function(link) {
                    if (link.media === 'print') {
                        link.media = 'all';
                    }
                });
            }, 3000);
            
            // Carregar imediatamente se a página já carregou
            if (document.readyState === 'complete') {
                links.forEach(function(link) {
                    link.media = 'all';
                });
            }
        })();
        </script>
        <?php
    }
    
    /**
     * Gera CSS crítico automaticamente se não existir (em background)
     */
    public function maybe_generate_critical() {
        // Não gerar automaticamente em ambientes específicos
        if (defined('DOING_AJAX') || defined('DOING_CRON') || defined('REST_REQUEST')) {
            return;
        }
        
        $url = $this->get_current_url();
        $device = $this->current_device;
        
        // Se já existe cache para este dispositivo, não fazer nada
        if ($this->cache->has($url, $device)) {
            return;
        }
        
        // Agendar geração assíncrona
        $this->schedule_async_generation($url, $device);
    }
    
    /**
     * Agenda geração assíncrona de CSS crítico
     */
    private function schedule_async_generation($url, $device = 'desktop') {
        // Usar transient para evitar múltiplas gerações simultâneas
        $lock_key = 'ccc_generating_' . md5($url . $device);
        
        if (get_transient($lock_key)) {
            return;
        }
        
        // Definir lock por 5 minutos
        set_transient($lock_key, true, 300);
        
        // Usar shutdown hook para gerar após resposta ser enviada
        add_action('shutdown', function() use ($url, $device, $lock_key) {
            // Ignorar se abort foi chamado
            if (connection_aborted()) {
                delete_transient($lock_key);
                return;
            }
            
            // Fechar conexão com o browser
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            
            // Gerar CSS crítico para o dispositivo
            $this->generator->generate($url, false, $device);
            
            // Remover lock
            delete_transient($lock_key);
        });
    }
    
    /**
     * Verifica se deve aplicar CSS crítico na página atual
     */
    private function should_apply_critical() {
        // Não aplicar no admin
        if (is_admin()) {
            return false;
        }
        
        // Não aplicar para usuários logados (opcional)
        // if (is_user_logged_in()) {
        //     return false;
        // }
        
        // Não aplicar em preview
        if (is_preview()) {
            return false;
        }
        
        // Verificar post types permitidos
        if (is_singular()) {
            $post_type = get_post_type();
            $allowed_types = $this->settings['post_types'] ?? ['post', 'page'];
            
            if (!in_array($post_type, $allowed_types)) {
                return false;
            }
        }
        
        return true;
    }
}

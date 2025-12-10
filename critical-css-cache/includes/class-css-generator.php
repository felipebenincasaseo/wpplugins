<?php
/**
 * Gerador de CSS Crítico
 * 
 * Responsável por buscar o HTML da página, coletar CSS e gerar o CSS crítico
 */

if (!defined('ABSPATH')) {
    exit;
}

class CCC_CSS_Generator {
    
    private $cache;
    private $extractor;
    private $settings;
    
    public function __construct($cache) {
        $this->cache = $cache;
        $this->extractor = new CCC_CSS_Extractor();
        $this->settings = get_option('ccc_settings', []);
    }
    
    /**
     * Gera CSS crítico para uma URL
     */
    public function generate($url, $force = false, $device = 'desktop') {
        // Verificar cache existente
        if (!$force && $this->cache->has($url, $device)) {
            return $this->cache->get($url, $device);
        }
        
        // Verificar se URL está excluída
        if ($this->is_url_excluded($url)) {
            return new WP_Error('url_excluded', 'URL está na lista de exclusão');
        }
        
        // Verificar método de geração
        $method = $this->settings['generation_method'] ?? 'php';
        
        if ($method === 'external') {
            return $this->generate_external($url, $device);
        }
        
        return $this->generate_php($url, $device);
    }
    
    /**
     * Gera CSS crítico para ambos dispositivos
     */
    public function generate_all_devices($url, $force = false) {
        $results = [];
        
        // Gerar para desktop
        $results['desktop'] = $this->generate($url, $force, 'desktop');
        
        // Gerar para mobile se habilitado
        if (!empty($this->settings['mobile_enabled'])) {
            $results['mobile'] = $this->generate($url, $force, 'mobile');
        }
        
        return $results;
    }
    
    /**
     * Obtém configurações de viewport para o dispositivo
     */
    private function get_viewport_config($device) {
        if ($device === 'mobile') {
            return [
                'width' => $this->settings['mobile_viewport_width'] ?? 375,
                'height' => $this->settings['mobile_viewport_height'] ?? 812,
            ];
        }
        
        return [
            'width' => $this->settings['viewport_width'] ?? 1300,
            'height' => $this->settings['viewport_height'] ?? 900,
        ];
    }
    
    /**
     * Gera CSS crítico usando PHP puro
     */
    private function generate_php($url, $device = 'desktop') {
        // Buscar HTML da página
        $html = $this->fetch_html($url);
        
        if (is_wp_error($html)) {
            return $html;
        }
        
        // Extrair URLs de CSS da página
        $css_urls = $this->extract_css_urls($html, $url);
        
        // Buscar conteúdo de todos os CSS
        $all_css = $this->fetch_all_css($css_urls);
        
        if (empty($all_css)) {
            return new WP_Error('no_css', 'Nenhum CSS encontrado na página');
        }
        
        // Filtrar CSS baseado no dispositivo
        $viewport = $this->get_viewport_config($device);
        $filtered_css = $this->filter_css_for_device($all_css, $device, $viewport);
        
        // Extrair CSS crítico
        $critical_css = $this->extractor->extract($html, $filtered_css);
        
        if (empty($critical_css)) {
            return new WP_Error('no_critical', 'Não foi possível extrair CSS crítico');
        }
        
        // Salvar no cache
        $this->cache->set($url, $critical_css, [
            'method' => 'php',
            'device' => $device,
            'viewport' => $viewport,
            'css_sources' => count($css_urls),
            'original_size' => strlen($all_css),
            'generated_at' => current_time('mysql'),
        ], $device);
        
        return $critical_css;
    }
    
    /**
     * Filtra CSS baseado no dispositivo e viewport
     */
    private function filter_css_for_device($css, $device, $viewport) {
        $width = $viewport['width'];
        $breakpoint = $this->settings['mobile_breakpoint'] ?? 768;
        
        // Processar media queries
        $filtered = $css;
        
        // Regex para encontrar media queries
        preg_match_all('/@media\s*([^{]+)\{((?:[^{}]|\{[^{}]*\})*)\}/is', $css, $matches, PREG_SET_ORDER);
        
        foreach ($matches as $match) {
            $media_condition = $match[1];
            $media_content = $match[2];
            
            // Verificar se a media query se aplica ao dispositivo
            if (!$this->media_query_applies($media_condition, $width, $device)) {
                // Remover media query que não se aplica
                $filtered = str_replace($match[0], '', $filtered);
            } else {
                // Manter apenas o conteúdo, sem o wrapper da media query
                // para media queries que sempre se aplicam ao viewport
                if ($this->is_always_applicable_media($media_condition, $width)) {
                    $filtered = str_replace($match[0], $media_content, $filtered);
                }
            }
        }
        
        return $filtered;
    }
    
    /**
     * Verifica se uma media query se aplica ao dispositivo
     */
    private function media_query_applies($condition, $viewport_width, $device) {
        $condition = strtolower(trim($condition));
        
        // Media queries de print não se aplicam
        if (strpos($condition, 'print') !== false && strpos($condition, 'screen') === false) {
            return false;
        }
        
        // Extrair min-width
        if (preg_match('/min-width\s*:\s*(\d+)/', $condition, $min_match)) {
            $min_width = (int) $min_match[1];
            if ($viewport_width < $min_width) {
                return false;
            }
        }
        
        // Extrair max-width
        if (preg_match('/max-width\s*:\s*(\d+)/', $condition, $max_match)) {
            $max_width = (int) $max_match[1];
            if ($viewport_width > $max_width) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Verifica se media query sempre se aplica (pode ter conteúdo extraído)
     */
    private function is_always_applicable_media($condition, $viewport_width) {
        $condition = strtolower(trim($condition));
        
        // Se só tem "screen" ou "all", é sempre aplicável
        if (preg_match('/^\s*(screen|all)\s*$/', $condition)) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Gera CSS crítico usando API externa
     */
    private function generate_external($url, $device = 'desktop') {
        $api_url = $this->settings['external_api_url'] ?? '';
        $api_key = $this->settings['external_api_key'] ?? '';
        
        if (empty($api_url)) {
            return new WP_Error('no_api_url', 'URL da API externa não configurada');
        }
        
        $viewport = $this->get_viewport_config($device);
        
        $response = wp_remote_post($api_url, [
            'timeout' => 60,
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
            ],
            'body' => json_encode([
                'url' => $url,
                'width' => $viewport['width'],
                'height' => $viewport['height'],
                'device' => $device,
            ]),
        ]);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (!isset($data['css'])) {
            return new WP_Error('api_error', 'Resposta inválida da API');
        }
        
        $critical_css = $data['css'];
        
        // Salvar no cache
        $this->cache->set($url, $critical_css, [
            'method' => 'external',
            'device' => $device,
            'viewport' => $viewport,
            'api_url' => $api_url,
            'generated_at' => current_time('mysql'),
        ], $device);
        
        return $critical_css;
    }
    
    /**
     * Busca o HTML de uma URL
     */
    private function fetch_html($url) {
        // Adicionar parâmetro para evitar recursão
        $url = add_query_arg('ccc_bypass', '1', $url);
        
        $response = wp_remote_get($url, [
            'timeout' => 30,
            'sslverify' => false,
            'headers' => [
                'User-Agent' => 'Critical-CSS-Cache/1.0',
            ],
        ]);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $status = wp_remote_retrieve_response_code($response);
        
        if ($status !== 200) {
            return new WP_Error('http_error', 'Erro HTTP: ' . $status);
        }
        
        return wp_remote_retrieve_body($response);
    }
    
    /**
     * Extrai URLs de CSS do HTML
     */
    private function extract_css_urls($html, $base_url) {
        $css_urls = [];
        
        // Encontrar links de stylesheet
        preg_match_all('/<link[^>]+rel=["\']stylesheet["\'][^>]*>/i', $html, $links);
        
        foreach ($links[0] as $link) {
            if (preg_match('/href=["\']([^"\']+)["\']/', $link, $href)) {
                $css_url = $this->resolve_url($href[1], $base_url);
                if ($css_url && !$this->is_css_excluded($css_url)) {
                    $css_urls[] = $css_url;
                }
            }
        }
        
        // Encontrar CSS inline em <style>
        preg_match_all('/<style[^>]*>(.*?)<\/style>/is', $html, $styles);
        
        foreach ($styles[1] as $style) {
            // Inline CSS será retornado como array especial
            if (!empty(trim($style))) {
                $css_urls[] = ['inline' => $style];
            }
        }
        
        return $css_urls;
    }
    
    /**
     * Busca conteúdo de todos os arquivos CSS
     */
    private function fetch_all_css($css_urls) {
        $all_css = '';
        
        foreach ($css_urls as $source) {
            if (is_array($source) && isset($source['inline'])) {
                // CSS inline
                $all_css .= $source['inline'] . "\n";
            } else {
                // CSS externo
                $css = $this->fetch_css_file($source);
                if (!is_wp_error($css)) {
                    // Resolver URLs relativas dentro do CSS (para fontes, imagens, etc.)
                    $css = $this->resolve_css_urls($css, $source);
                    $all_css .= $css . "\n";
                }
            }
        }
        
        return $all_css;
    }
    
    /**
     * Busca um arquivo CSS
     */
    private function fetch_css_file($url) {
        // Tentar buscar localmente primeiro
        $local_path = $this->url_to_local_path($url);
        
        if ($local_path && file_exists($local_path)) {
            return file_get_contents($local_path);
        }
        
        // Buscar remotamente
        $response = wp_remote_get($url, [
            'timeout' => 15,
            'sslverify' => false,
        ]);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        return wp_remote_retrieve_body($response);
    }
    
    /**
     * Converte URL para caminho local
     */
    private function url_to_local_path($url) {
        $site_url = site_url();
        $content_url = content_url();
        
        // Verificar se é URL do site
        if (strpos($url, $site_url) === 0) {
            $relative = str_replace($site_url, '', $url);
            return ABSPATH . ltrim($relative, '/');
        }
        
        // Verificar se é URL de conteúdo
        if (strpos($url, $content_url) === 0) {
            $relative = str_replace($content_url, '', $url);
            return WP_CONTENT_DIR . $relative;
        }
        
        return false;
    }
    
    /**
     * Resolve URLs relativas para absolutas
     */
    private function resolve_url($url, $base_url) {
        // URL já absoluta
        if (preg_match('/^https?:\/\//', $url)) {
            return $url;
        }
        
        // URL protocol-relative
        if (strpos($url, '//') === 0) {
            $parsed = parse_url($base_url);
            return $parsed['scheme'] . ':' . $url;
        }
        
        // URL relativa
        $parsed = parse_url($base_url);
        $base = $parsed['scheme'] . '://' . $parsed['host'];
        
        if (isset($parsed['port'])) {
            $base .= ':' . $parsed['port'];
        }
        
        if (strpos($url, '/') === 0) {
            // URL relativa à raiz
            return $base . $url;
        }
        
        // URL relativa ao diretório atual
        $path = isset($parsed['path']) ? dirname($parsed['path']) : '';
        return $base . $path . '/' . $url;
    }
    
    /**
     * Resolve URLs dentro do CSS (fontes, imagens)
     */
    private function resolve_css_urls($css, $css_url) {
        $base_url = dirname($css_url) . '/';
        
        // Resolver url()
        $css = preg_replace_callback('/url\(["\']?([^)"\']+)["\']?\)/', function($matches) use ($base_url) {
            $url = $matches[1];
            
            // Ignorar data URIs e URLs absolutas
            if (strpos($url, 'data:') === 0 || preg_match('/^https?:\/\//', $url)) {
                return $matches[0];
            }
            
            $resolved = $this->resolve_url($url, $base_url);
            return 'url("' . $resolved . '")';
        }, $css);
        
        return $css;
    }
    
    /**
     * Verifica se URL está excluída
     */
    private function is_url_excluded($url) {
        $exclude_urls = $this->settings['exclude_urls'] ?? [];
        
        foreach ($exclude_urls as $pattern) {
            if (empty($pattern)) continue;
            
            // Suporte a wildcards simples
            $regex = str_replace('*', '.*', preg_quote($pattern, '/'));
            if (preg_match('/^' . $regex . '$/i', $url)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Verifica se arquivo CSS deve ser excluído
     */
    private function is_css_excluded($url) {
        // Excluir CSS de admin
        if (strpos($url, '/wp-admin/') !== false) {
            return true;
        }
        
        // Excluir CSS de editor
        if (strpos($url, '/wp-includes/css/editor') !== false) {
            return true;
        }
        
        // Excluir dashicons
        if (strpos($url, 'dashicons') !== false) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Gera CSS crítico para múltiplas URLs
     */
    public function generate_batch($urls, $force = false) {
        $results = [];
        
        foreach ($urls as $url) {
            $result = $this->generate($url, $force);
            
            $results[$url] = [
                'success' => !is_wp_error($result),
                'message' => is_wp_error($result) ? $result->get_error_message() : 'CSS gerado com sucesso',
                'size' => is_wp_error($result) ? 0 : strlen($result),
            ];
        }
        
        return $results;
    }
    
    /**
     * Gera CSS crítico para posts/páginas específicos
     */
    public function generate_for_post_types($post_types = [], $limit = 50, $force = false) {
        if (empty($post_types)) {
            $post_types = $this->settings['post_types'] ?? ['post', 'page'];
        }
        
        $posts = get_posts([
            'post_type' => $post_types,
            'post_status' => 'publish',
            'posts_per_page' => $limit,
            'orderby' => 'modified',
            'order' => 'DESC',
        ]);
        
        $urls = [];
        foreach ($posts as $post) {
            $urls[] = get_permalink($post->ID);
        }
        
        // Adicionar home
        $urls[] = home_url('/');
        
        return $this->generate_batch($urls, $force);
    }
}

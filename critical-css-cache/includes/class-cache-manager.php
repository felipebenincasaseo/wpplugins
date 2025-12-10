<?php
/**
 * Gerenciador de Cache para CSS Crítico
 */

if (!defined('ABSPATH')) {
    exit;
}

class CCC_Cache_Manager {
    
    private $cache_dir;
    private $settings;
    
    public function __construct() {
        $this->cache_dir = CCC_CACHE_DIR;
        $this->settings = get_option('ccc_settings', []);
        $this->ensure_cache_dir();
    }
    
    private function ensure_cache_dir() {
        if (!file_exists($this->cache_dir)) {
            wp_mkdir_p($this->cache_dir);
            
            // Proteger diretório
            file_put_contents($this->cache_dir . '.htaccess', "Deny from all\n");
            file_put_contents($this->cache_dir . 'index.php', "<?php // Silence is golden");
        }
    }
    
    /**
     * Gera uma chave de cache única baseada na URL e tipo de dispositivo
     */
    public function generate_key($url, $device = 'desktop') {
        $parsed = parse_url($url);
        $path = isset($parsed['path']) ? $parsed['path'] : '/';
        $query = isset($parsed['query']) ? '?' . $parsed['query'] : '';
        
        // Criar hash único incluindo device
        $key = md5($path . $query . $device);
        
        // Criar nome legível para debug
        $readable = preg_replace('/[^a-zA-Z0-9\-_]/', '-', trim($path, '/'));
        $readable = substr($readable, 0, 50) ?: 'home';
        
        // Adicionar sufixo do device
        $device_suffix = ($device === 'mobile') ? '-mobile' : '-desktop';
        
        return $readable . $device_suffix . '-' . $key;
    }
    
    /**
     * Obtém o caminho do arquivo de cache
     */
    public function get_cache_path($url, $device = 'desktop') {
        $key = $this->generate_key($url, $device);
        return $this->cache_dir . $key . '.css';
    }
    
    /**
     * Obtém o caminho do arquivo de metadados
     */
    private function get_meta_path($url, $device = 'desktop') {
        $key = $this->generate_key($url, $device);
        return $this->cache_dir . $key . '.meta.json';
    }
    
    /**
     * Verifica se existe cache válido para a URL
     */
    public function has($url, $device = 'desktop') {
        $cache_path = $this->get_cache_path($url, $device);
        $meta_path = $this->get_meta_path($url, $device);
        
        if (!file_exists($cache_path) || !file_exists($meta_path)) {
            return false;
        }
        
        $meta = $this->get_meta($url, $device);
        if (!$meta) {
            return false;
        }
        
        // Verificar TTL
        $ttl = isset($this->settings['cache_ttl']) ? $this->settings['cache_ttl'] : 86400 * 7;
        if (time() - $meta['created'] > $ttl) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Obtém o CSS crítico cacheado
     */
    public function get($url, $device = 'desktop') {
        if (!$this->has($url, $device)) {
            return false;
        }
        
        $cache_path = $this->get_cache_path($url, $device);
        return file_get_contents($cache_path);
    }
    
    /**
     * Obtém metadados do cache
     */
    public function get_meta($url, $device = 'desktop') {
        $meta_path = $this->get_meta_path($url, $device);
        
        if (!file_exists($meta_path)) {
            return false;
        }
        
        $content = file_get_contents($meta_path);
        return json_decode($content, true);
    }
    
    /**
     * Salva CSS crítico no cache
     */
    public function set($url, $css, $additional_meta = [], $device = 'desktop') {
        $this->ensure_cache_dir();
        
        $cache_path = $this->get_cache_path($url, $device);
        $meta_path = $this->get_meta_path($url, $device);
        
        // Minificar se configurado
        if (!empty($this->settings['minify'])) {
            $css = $this->minify_css($css);
        }
        
        // Salvar CSS
        $saved = file_put_contents($cache_path, $css);
        
        if ($saved === false) {
            return new WP_Error('cache_write_error', 'Não foi possível salvar o cache');
        }
        
        // Salvar metadados
        $meta = array_merge([
            'url' => $url,
            'device' => $device,
            'created' => time(),
            'size' => strlen($css),
            'size_formatted' => size_format(strlen($css)),
            'key' => $this->generate_key($url, $device),
        ], $additional_meta);
        
        file_put_contents($meta_path, json_encode($meta, JSON_PRETTY_PRINT));
        
        return true;
    }
    
    /**
     * Remove cache de uma URL específica
     */
    public function delete($url, $device = null) {
        // Se device não especificado, deletar ambos
        if ($device === null) {
            $this->delete($url, 'desktop');
            $this->delete($url, 'mobile');
            return true;
        }
        
        $cache_path = $this->get_cache_path($url, $device);
        $meta_path = $this->get_meta_path($url, $device);
        
        if (file_exists($cache_path)) {
            unlink($cache_path);
        }
        
        if (file_exists($meta_path)) {
            unlink($meta_path);
        }
        
        return true;
    }
    
    /**
     * Limpa todo o cache
     */
    public function clear_all() {
        $files = glob($this->cache_dir . '*');
        
        foreach ($files as $file) {
            if (is_file($file) && basename($file) !== '.htaccess' && basename($file) !== 'index.php') {
                unlink($file);
            }
        }
        
        return true;
    }
    
    /**
     * Remove caches expirados
     */
    public function cleanup_expired() {
        $meta_files = glob($this->cache_dir . '*.meta.json');
        $ttl = isset($this->settings['cache_ttl']) ? $this->settings['cache_ttl'] : 86400 * 7;
        $cleaned = 0;
        
        foreach ($meta_files as $meta_file) {
            $content = file_get_contents($meta_file);
            $meta = json_decode($content, true);
            
            if (!$meta || !isset($meta['created'])) {
                continue;
            }
            
            if (time() - $meta['created'] > $ttl) {
                // Remover CSS e meta
                $css_file = str_replace('.meta.json', '.css', $meta_file);
                
                if (file_exists($css_file)) {
                    unlink($css_file);
                }
                unlink($meta_file);
                $cleaned++;
            }
        }
        
        return $cleaned;
    }
    
    /**
     * Obtém estatísticas do cache
     */
    public function get_stats() {
        $css_files = glob($this->cache_dir . '*.css');
        $meta_files = glob($this->cache_dir . '*.meta.json');
        
        $total_size = 0;
        $items = [];
        
        foreach ($meta_files as $meta_file) {
            $content = file_get_contents($meta_file);
            $meta = json_decode($content, true);
            
            if ($meta) {
                $css_file = str_replace('.meta.json', '.css', $meta_file);
                $meta['exists'] = file_exists($css_file);
                $meta['age'] = human_time_diff($meta['created']);
                $meta['expired'] = (time() - $meta['created']) > ($this->settings['cache_ttl'] ?? 604800);
                $total_size += $meta['size'] ?? 0;
                $items[] = $meta;
            }
        }
        
        // Ordenar por data de criação (mais recente primeiro)
        usort($items, function($a, $b) {
            return ($b['created'] ?? 0) - ($a['created'] ?? 0);
        });
        
        return [
            'total_files' => count($css_files),
            'total_size' => $total_size,
            'total_size_formatted' => size_format($total_size),
            'cache_dir' => $this->cache_dir,
            'items' => $items,
        ];
    }
    
    /**
     * Minifica CSS
     */
    private function minify_css($css) {
        // Remover comentários
        $css = preg_replace('!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $css);
        
        // Remover espaços em branco
        $css = str_replace(["\r\n", "\r", "\n", "\t"], '', $css);
        
        // Remover espaços extras
        $css = preg_replace('/\s+/', ' ', $css);
        
        // Remover espaços ao redor de caracteres especiais
        $css = preg_replace('/\s*([{}:;,>+~])\s*/', '$1', $css);
        
        // Remover últimos ponto e vírgula antes de fechar chave
        $css = preg_replace('/;}/', '}', $css);
        
        // Remover espaços no início e fim
        $css = trim($css);
        
        return $css;
    }
    
    /**
     * Obtém lista de URLs cacheadas
     */
    public function get_cached_urls() {
        $meta_files = glob($this->cache_dir . '*.meta.json');
        $urls = [];
        
        foreach ($meta_files as $meta_file) {
            $content = file_get_contents($meta_file);
            $meta = json_decode($content, true);
            
            if ($meta && isset($meta['url'])) {
                $urls[] = $meta['url'];
            }
        }
        
        return $urls;
    }
}

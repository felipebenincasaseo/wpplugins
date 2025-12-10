<?php
/**
 * Extrator de CSS Crítico
 * 
 * Analisa o HTML e CSS para identificar quais estilos são necessários
 * para renderizar o conteúdo above-the-fold
 */

if (!defined('ABSPATH')) {
    exit;
}

class CCC_CSS_Extractor {
    
    private $settings;
    private $viewport_width;
    private $viewport_height;
    
    // Seletores que são sempre críticos
    private $always_critical = [
        'html', 'body', ':root',
        '*', '*::before', '*::after',
        '@font-face', '@keyframes', '@media',
    ];
    
    // Pseudo-classes que devem ser mantidas
    private $keep_pseudos = [
        ':hover', ':focus', ':active', ':visited',
        ':first-child', ':last-child', ':nth-child',
        '::before', '::after', '::placeholder',
    ];
    
    public function __construct() {
        $this->settings = get_option('ccc_settings', []);
        $this->viewport_width = $this->settings['viewport_width'] ?? 1300;
        $this->viewport_height = $this->settings['viewport_height'] ?? 900;
    }
    
    /**
     * Extrai CSS crítico de HTML e CSS
     */
    public function extract($html, $css_content) {
        // Parse do HTML para obter elementos visíveis
        $visible_selectors = $this->get_visible_selectors($html);
        
        // Adicionar seletores incluídos forçadamente
        $include_selectors = $this->settings['include_selectors'] ?? [];
        $visible_selectors = array_merge($visible_selectors, $include_selectors);
        
        // Excluir seletores configurados
        $exclude_selectors = $this->settings['exclude_selectors'] ?? [];
        
        // Extrair regras CSS críticas
        $critical_css = $this->extract_critical_rules($css_content, $visible_selectors, $exclude_selectors);
        
        return $critical_css;
    }
    
    /**
     * Obtém seletores de elementos visíveis no HTML
     */
    private function get_visible_selectors($html) {
        $selectors = [];
        
        // Usar DOMDocument para parsear HTML
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        
        $xpath = new DOMXPath($dom);
        
        // Obter todos os elementos
        $elements = $xpath->query('//*');
        
        foreach ($elements as $element) {
            // Tag name
            $tag = strtolower($element->tagName);
            if (!in_array($tag, $selectors)) {
                $selectors[] = $tag;
            }
            
            // IDs
            $id = $element->getAttribute('id');
            if ($id) {
                $selectors[] = '#' . $id;
                $selectors[] = $tag . '#' . $id;
            }
            
            // Classes
            $classes = $element->getAttribute('class');
            if ($classes) {
                $class_list = preg_split('/\s+/', trim($classes));
                foreach ($class_list as $class) {
                    if ($class) {
                        $selectors[] = '.' . $class;
                        $selectors[] = $tag . '.' . $class;
                    }
                }
            }
            
            // Atributos comuns
            foreach (['type', 'name', 'role', 'data-*'] as $attr) {
                if ($attr === 'data-*') {
                    // Atributos data-*
                    foreach ($element->attributes as $attribute) {
                        if (strpos($attribute->name, 'data-') === 0) {
                            $selectors[] = '[' . $attribute->name . ']';
                            $selectors[] = $tag . '[' . $attribute->name . ']';
                        }
                    }
                } else {
                    $value = $element->getAttribute($attr);
                    if ($value) {
                        $selectors[] = '[' . $attr . '="' . $value . '"]';
                        $selectors[] = $tag . '[' . $attr . '="' . $value . '"]';
                    }
                }
            }
        }
        
        // Adicionar seletores sempre críticos
        $selectors = array_merge($selectors, $this->always_critical);
        
        return array_unique($selectors);
    }
    
    /**
     * Extrai regras CSS que correspondem aos seletores visíveis
     */
    private function extract_critical_rules($css, $visible_selectors, $exclude_selectors) {
        $critical = '';
        
        // Normalizar CSS
        $css = $this->normalize_css($css);
        
        // Processar @font-face primeiro (sempre crítico)
        preg_match_all('/@font-face\s*\{[^}]+\}/is', $css, $font_faces);
        if (!empty($font_faces[0])) {
            $critical .= implode("\n", $font_faces[0]) . "\n";
        }
        
        // Processar @keyframes
        preg_match_all('/@keyframes\s+[\w-]+\s*\{[^}]+(\{[^}]*\}[^}]*)*\}/is', $css, $keyframes);
        if (!empty($keyframes[0])) {
            $critical .= implode("\n", $keyframes[0]) . "\n";
        }
        
        // Processar CSS Variables (:root)
        preg_match_all('/:root\s*\{[^}]+\}/is', $css, $root_vars);
        if (!empty($root_vars[0])) {
            $critical .= implode("\n", $root_vars[0]) . "\n";
        }
        
        // Processar @media queries
        preg_match_all('/@media[^{]+\{((?:[^{}]|\{[^{}]*\})*)\}/is', $css, $media_queries, PREG_SET_ORDER);
        
        foreach ($media_queries as $media) {
            $media_critical = $this->extract_rules_from_block($media[1], $visible_selectors, $exclude_selectors);
            if (!empty(trim($media_critical))) {
                // Extrair a condição da media query
                preg_match('/@media[^{]+/', $media[0], $condition);
                $critical .= $condition[0] . "{\n" . $media_critical . "}\n";
            }
        }
        
        // Remover media queries do CSS principal para processar regras soltas
        $css_without_media = preg_replace('/@media[^{]+\{((?:[^{}]|\{[^{}]*\})*)\}/is', '', $css);
        $css_without_media = preg_replace('/@font-face\s*\{[^}]+\}/is', '', $css_without_media);
        $css_without_media = preg_replace('/@keyframes\s+[\w-]+\s*\{[^}]+(\{[^}]*\}[^}]*)*\}/is', '', $css_without_media);
        
        // Processar regras principais
        $main_rules = $this->extract_rules_from_block($css_without_media, $visible_selectors, $exclude_selectors);
        $critical = $main_rules . $critical;
        
        return $critical;
    }
    
    /**
     * Extrai regras de um bloco CSS
     */
    private function extract_rules_from_block($css_block, $visible_selectors, $exclude_selectors) {
        $critical = '';
        
        // Encontrar todas as regras CSS
        preg_match_all('/([^{]+)\{([^}]+)\}/s', $css_block, $rules, PREG_SET_ORDER);
        
        foreach ($rules as $rule) {
            $selector_group = trim($rule[1]);
            $declarations = trim($rule[2]);
            
            // Pular se vazio
            if (empty($selector_group) || empty($declarations)) {
                continue;
            }
            
            // Separar seletores múltiplos
            $selectors = array_map('trim', explode(',', $selector_group));
            $matching_selectors = [];
            
            foreach ($selectors as $selector) {
                // Verificar exclusão
                if ($this->is_excluded($selector, $exclude_selectors)) {
                    continue;
                }
                
                // Verificar se é crítico
                if ($this->is_critical_selector($selector, $visible_selectors)) {
                    $matching_selectors[] = $selector;
                }
            }
            
            // Se algum seletor é crítico, incluir a regra
            if (!empty($matching_selectors)) {
                $critical .= implode(",\n", $matching_selectors) . " {\n" . $declarations . "\n}\n";
            }
        }
        
        return $critical;
    }
    
    /**
     * Verifica se um seletor é crítico
     */
    private function is_critical_selector($selector, $visible_selectors) {
        // Sempre críticos
        foreach ($this->always_critical as $critical) {
            if ($selector === $critical || strpos($selector, $critical) === 0) {
                return true;
            }
        }
        
        // Seletores universais
        if ($selector === '*' || strpos($selector, '*') === 0) {
            return true;
        }
        
        // Remover pseudo-classes/elementos para comparação
        $base_selector = $this->strip_pseudo($selector);
        
        // Verificar correspondência direta
        if (in_array($base_selector, $visible_selectors)) {
            return true;
        }
        
        // Verificar correspondência parcial para seletores complexos
        foreach ($visible_selectors as $visible) {
            // Seletor exato
            if ($base_selector === $visible) {
                return true;
            }
            
            // Seletor começa com elemento visível
            if (strpos($base_selector, $visible . ' ') === 0 ||
                strpos($base_selector, $visible . '>') === 0 ||
                strpos($base_selector, $visible . '+') === 0 ||
                strpos($base_selector, $visible . '~') === 0 ||
                strpos($base_selector, $visible . '.') === 0 ||
                strpos($base_selector, $visible . '#') === 0 ||
                strpos($base_selector, $visible . '[') === 0) {
                return true;
            }
            
            // Seletor termina com elemento visível
            if (preg_match('/[\s>+~]' . preg_quote($visible, '/') . '$/', $base_selector)) {
                return true;
            }
            
            // Seletor contém elemento visível
            if (strpos($base_selector, ' ' . $visible . ' ') !== false ||
                strpos($base_selector, '>' . $visible . ' ') !== false ||
                strpos($base_selector, ' ' . $visible . '>') !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Remove pseudo-classes e pseudo-elementos de um seletor
     */
    private function strip_pseudo($selector) {
        // Remover pseudo-elementos
        $selector = preg_replace('/::[\w-]+(\([^)]*\))?/', '', $selector);
        
        // Remover pseudo-classes
        $selector = preg_replace('/:[\w-]+(\([^)]*\))?/', '', $selector);
        
        return trim($selector);
    }
    
    /**
     * Verifica se um seletor deve ser excluído
     */
    private function is_excluded($selector, $exclude_selectors) {
        foreach ($exclude_selectors as $exclude) {
            if (strpos($selector, $exclude) !== false) {
                return true;
            }
        }
        return false;
    }
    
    /**
     * Normaliza CSS removendo comentários e espaços extras
     */
    private function normalize_css($css) {
        // Remover comentários
        $css = preg_replace('!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $css);
        
        // Normalizar espaços em branco
        $css = preg_replace('/\s+/', ' ', $css);
        
        // Adicionar quebras de linha após } para facilitar parsing
        $css = str_replace('}', "}\n", $css);
        
        return $css;
    }
    
    /**
     * Estima se um elemento está above-the-fold baseado em heurísticas
     */
    public function estimate_above_fold($element, $position_in_dom) {
        // Heurísticas para elementos above-the-fold
        $above_fold_tags = ['header', 'nav', 'h1', 'h2', 'hero', 'banner', 'logo'];
        $above_fold_classes = ['header', 'nav', 'hero', 'banner', 'above-fold', 'top', 'main-header'];
        
        $tag = strtolower($element->tagName);
        $classes = strtolower($element->getAttribute('class'));
        $id = strtolower($element->getAttribute('id'));
        
        // Verificar tag
        if (in_array($tag, $above_fold_tags)) {
            return true;
        }
        
        // Verificar classes
        foreach ($above_fold_classes as $check) {
            if (strpos($classes, $check) !== false || strpos($id, $check) !== false) {
                return true;
            }
        }
        
        // Elementos no início do DOM são mais prováveis de estar above-the-fold
        if ($position_in_dom < 100) {
            return true;
        }
        
        return false;
    }
}

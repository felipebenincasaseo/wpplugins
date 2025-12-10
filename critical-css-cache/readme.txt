=== Critical CSS Cache ===
Contributors: felipe
Tags: critical css, performance, optimization, cache, above-the-fold, pagespeed
Requires at least: 5.0
Tested up to: 6.4
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Gera e cacheia CSS crítico (above-the-fold) para melhorar significativamente a performance do seu site WordPress.

== Description ==

Critical CSS Cache é um plugin que automaticamente extrai o CSS necessário para renderizar o conteúdo visível inicial (above-the-fold) de suas páginas e o injeta inline no `<head>`, permitindo que o restante do CSS seja carregado de forma assíncrona.

**Benefícios:**

* Melhora significativa no First Contentful Paint (FCP)
* Redução do Cumulative Layout Shift (CLS)
* Melhor pontuação no Google PageSpeed Insights
* Cache inteligente para evitar reprocessamento
* Carregamento assíncrono do CSS restante
* Preload automático de fontes críticas

**Recursos:**

* Geração automática de CSS crítico
* Cache em arquivos para máxima performance
* Painel administrativo completo
* Suporte a múltiplos post types
* Exclusão de URLs e seletores
* Integração com API externa (opcional)
* WP-CLI support (em breve)
* Limpeza automática de cache expirado

== Installation ==

1. Faça upload da pasta `critical-css-cache` para o diretório `/wp-content/plugins/`
2. Ative o plugin através do menu 'Plugins' no WordPress
3. Configure as opções em Configurações > Critical CSS
4. O CSS crítico será gerado automaticamente conforme as páginas são visitadas

== Frequently Asked Questions ==

= Como o plugin gera o CSS crítico? =

O plugin analisa o HTML de cada página, identifica os elementos visíveis e extrai apenas as regras CSS necessárias para renderizá-los. Este CSS é então cacheado e injetado inline no próximo carregamento.

= O plugin afeta o SEO? =

Sim, positivamente! Ao melhorar o tempo de carregamento e as métricas Core Web Vitals, o plugin pode contribuir para melhores rankings no Google.

= Posso excluir páginas específicas? =

Sim, você pode configurar padrões de URL para excluir páginas específicas da geração de CSS crítico.

= O cache é limpo automaticamente? =

O cache de cada página é limpo automaticamente quando o post é atualizado. Você também pode configurar um TTL (tempo de vida) para o cache.

= Funciona com page builders? =

Sim, o plugin funciona com qualquer page builder (Elementor, Divi, WPBakery, etc.) pois analisa o HTML final renderizado.

== Screenshots ==

1. Painel de configurações do plugin
2. Estatísticas do cache
3. Geração manual de CSS crítico

== Changelog ==

= 1.0.0 =
* Versão inicial
* Geração de CSS crítico via PHP
* Sistema de cache em arquivos
* Painel administrativo
* Carregamento assíncrono de CSS
* Preload de fontes
* Suporte a API externa

== Upgrade Notice ==

= 1.0.0 =
Versão inicial do plugin.

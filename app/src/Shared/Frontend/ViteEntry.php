<?php

declare(strict_types=1);

namespace Tag\Shared\Frontend;

use function str_ends_with;

/**
 * O que a página precisa carregar para uma entrada do Vite, já com as dependências resolvidas.
 *
 * Os caminhos são os do manifest (relativos a `build/`, como `assets/app-BvRk9kiK.js`); `ViteManifest::assetUrl()`
 * os transforma em URL.
 */
final readonly class ViteEntry
{
    /**
     * @param string       $file    arquivo da própria entrada (JS, ou CSS quando a entrada é um `.scss`)
     * @param list<string> $css     folhas de estilo da entrada e das dependências, na ordem de carregamento
     * @param list<string> $imports arquivos JS das dependências (módulos compartilhados), na ordem de dependência,
     *                              para `modulepreload`
     */
    public function __construct(
        public string $file,
        public array $css,
        public array $imports,
    ) {
    }

    /** Uma entrada `.scss` sai do Vite como um arquivo `.css`, que vai num <link>, não num <script>. */
    public function isStylesheet(): bool
    {
        return str_ends_with($this->file, '.css');
    }
}

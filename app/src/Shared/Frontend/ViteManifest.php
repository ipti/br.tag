<?php

declare(strict_types=1);

namespace Tag\Shared\Frontend;

use JsonException;

use function array_key_exists;
use function array_values;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function ltrim;
use function rtrim;
use function sprintf;

use const JSON_THROW_ON_ERROR;

/**
 * Lê o manifest do Vite (`build/.vite/manifest.json`) e resolve uma entrada para os arquivos que a página carrega.
 *
 * Puro: não usa o Yii nem o sistema de arquivos além de `fromFile()`, então tem teste unitário. Quem o monta e
 * registra os arquivos na página é o `TFrontend` (app/components/utils/TFrontend.php).
 *
 * A chave de cada entrada no manifest é o caminho do arquivo-fonte relativo a `frontend/`
 * (`pages/macete/lesson-plan-form.js`, `entries/app.js`, `styles/main.scss`).
 */
final class ViteManifest
{
    /**
     * @param array<string, array{file: string, css: list<string>, imports: list<string>}> $chunks
     */
    private function __construct(
        private readonly array $chunks,
        private readonly string $baseUrl,
    ) {
    }

    /**
     * @param string $baseUrl prefixo das URLs dos arquivos (o `base` do Vite), por exemplo `/build/`
     *
     * @throws ViteManifestException quando o arquivo não existe ou não é um manifest válido
     */
    public static function fromFile(string $path, string $baseUrl = '/build/'): self
    {
        if (!is_file($path)) {
            throw new ViteManifestException(sprintf(
                'Manifest do Vite não encontrado em %s. Rode `composer front:build` (ou `npm run build`).',
                $path,
            ));
        }

        $json = file_get_contents($path);
        if ($json === false) {
            throw new ViteManifestException(sprintf('Não foi possível ler o manifest do Vite em %s.', $path));
        }

        return self::fromJson($json, $baseUrl);
    }

    /**
     * @throws ViteManifestException quando o JSON é inválido ou alguma entrada não tem a forma esperada
     */
    public static function fromJson(string $json, string $baseUrl = '/build/'): self
    {
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ViteManifestException('O manifest do Vite não é um JSON válido: ' . $exception->getMessage(), 0, $exception);
        }

        if (!is_array($decoded)) {
            throw new ViteManifestException('O manifest do Vite deve ser um objeto JSON.');
        }

        $chunks = [];
        foreach ($decoded as $name => $chunk) {
            $chunks[(string) $name] = self::parseChunk((string) $name, $chunk);
        }

        return new self($chunks, rtrim($baseUrl, '/') . '/');
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->chunks);
    }

    /**
     * Resolve a entrada e todas as suas dependências, sem repetir arquivo.
     *
     * @throws ViteManifestException quando a entrada não existe no manifest
     */
    public function entry(string $name): ViteEntry
    {
        if (!$this->has($name)) {
            throw new ViteManifestException(sprintf(
                'A entrada "%s" não existe no manifest do Vite. Confira o nome (é o caminho relativo a frontend/, '
                . 'como "pages/macete/lesson-plan-form.js") e rode `composer front:build` depois de criar o arquivo.',
                $name,
            ));
        }

        $css = [];
        $imports = [];
        $this->collect($name, [], $css, $imports);

        return new ViteEntry($this->chunks[$name]['file'], $css, $imports);
    }

    /** URL pública de um arquivo do manifest (`assets/app-BvRk9kiK.js` vira `/build/assets/app-BvRk9kiK.js`). */
    public function assetUrl(string $file): string
    {
        return $this->baseUrl . ltrim($file, '/');
    }

    /**
     * Percurso em profundidade: primeiro as dependências, depois o próprio chunk, para o CSS e o `modulepreload`
     * saírem na ordem em que o navegador precisa deles. `$visiting` corta ciclos de importação.
     *
     * @param list<string> $visiting
     * @param list<string> $css
     * @param list<string> $imports
     */
    private function collect(string $name, array $visiting, array &$css, array &$imports): void
    {
        if (in_array($name, $visiting, true) || !$this->has($name)) {
            return;
        }

        $chunk = $this->chunks[$name];
        $path = [...$visiting, $name];

        foreach ($chunk['imports'] as $import) {
            $this->collect($import, $path, $css, $imports);
            if ($this->has($import) && !in_array($this->chunks[$import]['file'], $imports, true)) {
                $imports[] = $this->chunks[$import]['file'];
            }
        }

        foreach ($chunk['css'] as $file) {
            if (!in_array($file, $css, true)) {
                $css[] = $file;
            }
        }
    }

    /**
     * @return array{file: string, css: list<string>, imports: list<string>}
     */
    private static function parseChunk(string $name, mixed $chunk): array
    {
        if (!is_array($chunk) || !isset($chunk['file']) || !is_string($chunk['file']) || $chunk['file'] === '') {
            throw new ViteManifestException(sprintf('A entrada "%s" do manifest do Vite não tem o campo "file".', $name));
        }

        return [
            'file' => $chunk['file'],
            'css' => self::stringList($chunk['css'] ?? [], $name, 'css'),
            'imports' => self::stringList($chunk['imports'] ?? [], $name, 'imports'),
        ];
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value, string $name, string $field): array
    {
        if (!is_array($value)) {
            throw new ViteManifestException(sprintf('O campo "%s" da entrada "%s" do manifest do Vite deve ser uma lista.', $field, $name));
        }

        $list = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new ViteManifestException(sprintf('O campo "%s" da entrada "%s" do manifest do Vite deve ter só textos.', $field, $name));
            }
            $list[] = $item;
        }

        return array_values($list);
    }
}

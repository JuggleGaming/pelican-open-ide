<?php

namespace JuggleGaming\OpenInIde\Enums;

use App\Enums\TablerIcon;

/**
 * The IDEs the button can open.
 *
 * VS Code opens the "Pelican Servers (unofficial)" extension (joanfo1456.pelican-servers),
 * the JetBrains IDEs the "Pelican Panel Integration (unofficial)" plugin through the JetBrains Toolbox.
 */
enum Ide: string
{
    case VsCode = 'vscode';

    case Idea = 'idea';
    case PhpStorm = 'phpstorm';
    case WebStorm = 'webstorm';
    case PyCharm = 'pycharm';
    case GoLand = 'goland';
    case CLion = 'clion';
    case Rider = 'rider';
    case RubyMine = 'rubymine';
    case RustRover = 'rustrover';

    private const VSCODE_EXTENSION = 'joanfo1456.pelican-servers';

    public function getLabel(): string
    {
        return match ($this) {
            self::VsCode => 'VS Code',
            self::Idea => 'IntelliJ IDEA',
            self::PhpStorm => 'PhpStorm',
            self::WebStorm => 'WebStorm',
            self::PyCharm => 'PyCharm',
            self::GoLand => 'GoLand',
            self::CLion => 'CLion',
            self::Rider => 'Rider',
            self::RubyMine => 'RubyMine',
            self::RustRover => 'RustRover',
        };
    }

    public function isVsCode(): bool
    {
        return $this === self::VsCode;
    }

    public function getIcon(): TablerIcon
    {
        return $this->isVsCode() ? TablerIcon::BrandVscode : TablerIcon::Code;
    }

    /**
     * The address the IDE's plugin handles.
     *
     * @param  string  $path  folder or file inside the server, relative to its root
     */
    public function getUrl(string $panel, string $server, string $code, string $path, bool $isFile): string
    {
        $path = trim($path, '/');

        if ($this->isVsCode()) {
            // Base64url, because VS Code decodes the query before the extension splits it, which would break names with "&" or "+".
            $query = ['panel' => $panel, 'server' => $server, 'code' => $code];
            if ($path !== '') {
                $query[$isFile ? 'file' : 'folder'] = rtrim(strtr(base64_encode($path), '+/', '-_'), '=');
            }

            return 'vscode://' . self::VSCODE_EXTENSION . '/open?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        return 'jetbrains://' . $this->value . '/pelican/open?' . http_build_query([
            'panel' => $panel,
            'server' => $server,
            'path' => '/' . $path,
            'type' => $isFile ? 'file' : 'dir',
            'code' => $code,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param  Ide[]|null  $ides  default: all of them
     * @return array<string, string> labels by key, for form options
     */
    public static function options(?array $ides = null): array
    {
        $options = [];
        foreach ($ides ?? self::cases() as $ide) {
            $options[$ide->value] = $ide->getLabel();
        }

        return $options;
    }
}

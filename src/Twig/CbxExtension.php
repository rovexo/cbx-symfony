<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Twig;

use Rovexo\CbxCore\Framework\Texts\Text;
use Rovexo\CbxSymfony\Http\PublicFiles;
use Rovexo\CbxSymfony\Start;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * What the bundle's templates ask CBX for.
 *
 *   cbx_text('LOGIN_TITLE', 'Sign in')   A text of CBX in the language of the request: the same texts, in the same
 *                                        twenty languages, as the shop's own pages. A store changes one in its
 *                                        customization folder (overrides.ini), as any other text of CBX.
 *                                        With one argument the English text is its own key: cbx_text('Password').
 *   cbx_asset('back-office.js')          The address of a file of the bundle's public folder (public/bundles/cbx),
 *                                        from the application's asset package where it has Symfony's Asset
 *                                        component (Http\PublicFiles). Where that adds no version, the time of the
 *                                        file's last change is behind it: a browser never keeps an old script or
 *                                        stylesheet after an update.
 */
class CbxExtension extends AbstractExtension
{
    public function __construct(protected Start $start, protected RequestStack $requestStack, protected ?PublicFiles $files = null)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('cbx_text', $this->getText(...)),
            new TwigFunction('cbx_asset', $this->getAsset(...)),
        ];
    }

    public function getText(string $key, ?string $english = null): string
    {
        $this->start->cbx();

        return (string) Text::_($key, $english);
    }

    /**
     * @param string $file Below the bundle's public folder: back-office.css
     */
    public function getAsset(string $file): string
    {
        $file = \ltrim($file, '/');
        $changed = @\filemtime(\dirname(__DIR__, 2) . '/public/' . $file);
        $files = $this->files ?? new PublicFiles($this->requestStack);

        return $files->getFileUrl('bundles/cbx/' . $file, ($changed === false) ? null : $changed);
    }
}

<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Platform\BackOfficeMenu;

/**
 * Where CBX's menu is in the back office: in the side bar of the bundle's frame, which prints CBX's own menu view
 * there (SymfonyDelivery, templates/_frame_sidebar.html.twig). CBX then prints none beside its screens.
 *
 * Without the frame (`cbx.back_office_frame: false`, for an application with a back-office layout of its own) the
 * menu is where CBX puts it by itself: in a column beside the screen.
 */
class SymfonyBackOfficeMenu implements BackOfficeMenu
{
    public function __construct(protected HostConfig $config)
    {
    }

    public function getPlace(): string
    {
        return $this->config->backOfficeFrame ? static::PLACE_HOST : static::PLACE_COLUMN;
    }
}

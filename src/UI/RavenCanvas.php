<?php

namespace Jovian\Toolkits\Raven\UI;

use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Toolkits\UI\TKCanvas;
use Surface\Toolkits\ToolkitException;
use Jovian\Toolkits\Raven\RavenWindow;
use Jovian\Toolkits\Raven\UI\Concerns\RavenNative;

/**
 * A Raven viewport that shows a frame from its memory. A viewport takes the size it is given, so the frame's size
 * never asks the layout for room; its pixel size is the size the last layout gave it, in the window's scale, and it
 * stretches the texture over itself.
 *
 * It starts with no texture. The first frame makes the texture from the memory's address, and each frame after
 * updates it, whatever its size. Raven copies what it is given, so nothing here keeps the memory, and it has no
 * partial update: the changed rects are not used. It takes rows of exactly width x 4 bytes: its calls have no stride.
 *
 * Its size is asked after every pump, as for any view (RavenNative::applyWatchSize), not from the viewport's resize
 * callback, which Raven calls inside its layout pass.
 */
class RavenCanvas extends TKCanvas
{
    use RavenNative {
        releaseNative as private releaseWidget;
    }

    /** R_INVALID_ID for none: the first frame makes it. */
    private int $texture = R_INVALID_ID;

    protected function bootstrapNative(): void
    {
        $this->adoptNative(Rwidget_create(R_WIDGET_VIEWPORT));
    }

    protected function readPixelSize(): array
    {
        Rviewport_get_pixel_size($this->control(), $width, $height);

        return [$width, $height];
    }

    protected function readScale(): float
    {
        /** @var RavenWindow $window */
        $window = $this->window();

        return Rwindow_get_scale($window->native());
    }

    protected function readFormat(): FormatSpec
    {
        return FormatSpec::rgba8Straight();
    }

    /**
     * @throws ToolkitException When the memory's rows are not exactly width x 4 bytes, or Raven makes no texture of it.
     */
    protected function applyMemory(PixelMemory $memory, array $rects): void
    {
        $row = $memory->width * 4;
        if ($memory->stride !== $row) {
            throw new ToolkitException("'{$this->path()}' takes rows of {$row} bytes, width x 4, and the memory's stride is {$memory->stride}.");
        }

        if ($this->texture !== R_INVALID_ID) {
            Rtexture_update($this->texture, $memory->address, $memory->width, $memory->height);

            return;
        }

        $texture = Rtexture_create_from_pixels($memory->address, $memory->width, $memory->height);
        if (Rtexture_is_valid($texture) !== R_TRUE) {
            throw new ToolkitException("Raven makes no texture of {$memory->width} by {$memory->height} pixels for '{$this->path()}'.");
        }

        $this->texture = $texture;
        Rviewport_set_texture($this->control, $texture);
    }

    protected function releaseNative(): void
    {
        if ($this->control !== 0 && Rwidget_is_valid($this->control) === R_TRUE) {
            Rviewport_set_texture($this->control, R_INVALID_ID);
        }

        $this->releaseWidget();

        if ($this->texture !== R_INVALID_ID && Rtexture_is_valid($this->texture) === R_TRUE) {
            Rtexture_destroy($this->texture);
        }
        $this->texture = R_INVALID_ID;
    }
}

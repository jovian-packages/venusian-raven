<?php

declare(strict_types=1);

use Jovian\Toolkits\Raven\UI\RavenCanvas;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Toolkits\Mail\Views\CanvasResized;
use Surface\Contracts\Toolkits\UI\TKCanvas;
use Surface\Engines\FrameResponse;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Toolkits\ToolkitException;
use Surface\Toolkits\ToolkitSession;

/*
| Raven's null renderer: no OS window. Uses the helpers of MenuBarTest.php and LabelTruncateTest.php (one core, one
| connected Raven for the process). The canvas is a viewport: its pixel size is the size the layout gave it in the
| window's scale, and it is asked after every pump, as any view that watches its size is. The null renderer shows
| nothing, so what a texture holds is not read here.
*/
afterEach(function (): void {
    foreach ($this->opened ?? [] as $window) {
        if ($window->isOpen()) {
            $window->close();
        }
    }
});

/** The CanvasResized mail held for the loop, taken out. @return list<CanvasResized> */
function canvasResizes(array $menus): array
{
    [, , $session] = $menus;

    return Closure::bind(function (): array {
        [$held, $this->latest] = [$this->latest, []];

        return array_values(array_filter($held, fn (object $m): bool => $m instanceof CanvasResized));
    }, $session, ToolkitSession::class)();
}

/** A drawn response whose frame gives $memory. */
function canvasFrame(PixelMemory $memory): FrameResponse
{
    $frame = new class($memory) implements Frame {
        public function __construct(private readonly PixelMemory $memory) {}

        public function size(): array
        {
            return [$this->memory->width, $this->memory->height];
        }

        public function scale(): float
        {
            return 1.0;
        }

        public function gives(): array
        {
            return [PixelMemory::class];
        }

        public function give(string $form): object
        {
            return $this->memory;
        }

        public function release(): void {}
    };

    return new FrameResponse($frame, FrameOutcome::DRAWN, [[0, 0, $memory->width, $memory->height]], []);
}

it('is made by the driver when a group asks for a canvas', function (): void {
    $menus = ravenMenus();
    $this->opened[] = $window = ravenWindow($menus);
    $canvas = $window->column('m')->canvas('draw');

    expect($canvas)->toBeInstanceOf(RavenCanvas::class)
        ->and($canvas)->toBeInstanceOf(TKCanvas::class)
        ->and($canvas->name())->toBe('draw');
});

it('reports its size in pixels, the window\'s scale and the one format Raven shows', function (float $scale): void {
    $menus = ravenMenus();
    $this->opened[] = $window = ravenWindow($menus);
    $canvas = $window->column('m')->canvas('draw')->fill();
    Rhost_window_set_size($window->native(), 900, 400, $scale);
    laidOut($window);

    $surface = $canvas->surface();
    [$width, $height] = $canvas->size();

    expect($surface->scale())->toBe($scale)
        ->and($width)->toBeGreaterThan(300)
        ->and($surface->size())->toBe([(int) round($width * $scale), (int) round($height * $scale)])
        ->and($surface->lends())->toBe([])
        ->and($surface->formats())->toEqual([FormatSpec::rgba8Straight()]);
})->with([1.0, 2.0]);

it('says once that its size changed while it is watched', function (): void {
    $menus = ravenMenus();
    $this->opened[] = $window = ravenWindow($menus);
    $canvas = $window->column('m')->canvas('draw')->fill()->watchSize();
    laidOut($window);
    canvasResizes($menus);

    Rhost_window_set_size($window->native(), 900, 400, 2.0);
    laidOut($window);
    $mail = canvasResizes($menus);
    laidOut($window);

    expect($mail)->toHaveCount(1)
        ->and([$mail[0]->width, $mail[0]->height])->toBe($canvas->surface()->size())
        ->and($mail[0]->scale)->toBe(2.0)
        ->and($mail[0]->path)->toBe($canvas->path())
        ->and(canvasResizes($menus))->toBe([]);
});

it('says its pixels changed for a change of scale alone', function (): void {
    $menus = ravenMenus();
    $this->opened[] = $window = ravenWindow($menus);
    $window->column('m')->canvas('draw')->fill()->watchSize();
    Rhost_window_set_size($window->native(), 900, 400, 1.0);
    laidOut($window);
    canvasResizes($menus);

    Rhost_window_set_size($window->native(), 900, 400, 2.0);
    laidOut($window);

    expect(canvasResizes($menus))->toHaveCount(1);
});

it('says nothing about its size while it is not watched', function (): void {
    $menus = ravenMenus();
    $this->opened[] = $window = ravenWindow($menus);
    $window->column('m')->canvas('draw')->fill();
    laidOut($window);
    canvasResizes($menus);

    Rhost_window_set_size($window->native(), 1000, 500, 2.0);
    laidOut($window);

    expect(canvasResizes($menus))->toBe([]);
});

it('says nothing about its size once it is removed', function (): void {
    $menus = ravenMenus();
    $this->opened[] = $window = ravenWindow($menus);
    $canvas = $window->column('m')->canvas('draw')->fill()->watchSize();
    laidOut($window);
    $canvas->remove();
    canvasResizes($menus);

    Rhost_window_set_size($window->native(), 1000, 500, 2.0);
    laidOut($window);

    expect(canvasResizes($menus))->toBe([]);
});

it('refuses by name memory whose rows are padded, and shows nothing of it', function (): void {
    $menus = ravenMenus();
    $this->opened[] = $window = ravenWindow($menus);
    $canvas = $window->column('m')->canvas('draw')->fill();
    laidOut($window);
    [$width, $height] = $canvas->surface()->size();
    $memory = new PixelMemory(4096, $width, $height, $width * 4 + 8, FormatSpec::rgba8Straight(), new stdClass());

    expect(fn () => $canvas->present(canvasFrame($memory)))
        ->toThrow(ToolkitException::class, "'{$canvas->path()}' takes rows of ".($width * 4).' bytes, width x 4, and the memory\'s stride is '.($width * 4 + 8).'.');
});

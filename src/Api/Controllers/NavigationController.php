<?php

declare(strict_types=1);

namespace Crom\Api\Controllers;

use Crom\Api\Controllers\Concerns\RespondsWithApi;
use Crom\Contracts\MenuRepository;
use Crom\Navigation\Nav;
use Crom\Navigation\NavItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NavigationController
{
    use RespondsWithApi;

    public function __construct(
        private readonly MenuRepository $menus,
        private readonly Nav $nav,
    ) {}

    public function tree(Request $request, string $handle): JsonResponse
    {
        return $this->cached($request, 'navigation', function () use ($handle) {
            abort_unless($this->menus->find($handle) !== null || app(\Crom\Contracts\CollectionRepository::class)->find($handle) !== null, 404);

            $items = $this->nav->for($handle);
            $data = $this->mapItems($items->all());

            return $this->json($this->serializer()->wrap($data));
        });
    }

    /**
     * @param  array<int, NavItem>  $items
     * @return array<int, array<string, mixed>>
     */
    private function mapItems(array $items): array
    {
        return array_map(function (NavItem $item) {
            return [
                'title' => $item->title(),
                'url' => $item->url(),
                'type' => $item->type(),
                'is_current' => $item->isCurrent,
                'is_active' => $item->isActive,
                'children' => $this->mapItems($item->children->all()),
            ];
        }, $items);
    }
}

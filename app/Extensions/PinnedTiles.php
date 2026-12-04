<?php

namespace App\Extensions;

use App\Models\User;
use Closure;

/**
 * Extra tiles next to Favorites on "My albums". Plugins register a resolver in
 * their service provider's boot():
 *
 *   app(PinnedTiles::class)->add(fn (User $user) => [
 *       'label' => __('my-plugin::tile.title'),   // read out in the section's heading
 *       'view' => 'my-plugin::tile',               // rendered inside its own <li>
 *       'data' => ['photos' => $photos],
 *   ]);
 *
 * The view usually renders the themeable block
 * <x-block name="pinned-tile" :href="..." :title="..." :count="..." :photo="..." icon="..." />.
 *
 * A resolver returns null when this person gets no tile. It runs on every load
 * of "My albums", so it must stay cheap. One that throws is reported and left
 * out, never breaking the page.
 */
class PinnedTiles
{
    /** @var list<Closure(User): ?array{label: string, view: string, data: array<string, mixed>}> */
    private array $resolvers = [];

    /** @param Closure(User): ?array{label: string, view: string, data: array<string, mixed>} $resolver */
    public function add(Closure $resolver): void
    {
        $this->resolvers[] = $resolver;
    }

    /** @return list<array{label: string, view: string, data: array<string, mixed>}> */
    public function for(User $user): array
    {
        return array_values(array_filter(array_map(
            fn (Closure $resolver) => rescue(fn () => $resolver($user)),
            $this->resolvers,
        )));
    }
}

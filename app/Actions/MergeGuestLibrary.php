<?php

declare(strict_types=1);

namespace App\Actions;

use App\DTOs\GuestLibraryItem;
use App\Enums\LibraryStatus;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Merges a guest's on-device library into their account after they sign in.
 * Watched beats to watch, and an existing account reaction is never overwritten.
 */
final class MergeGuestLibrary
{
    /**
     * @param array<int, array{
     *     imdb_id: string,
     *     title: string,
     *     poster?: string|null,
     *     year?: string|null,
     *     status: string,
     *     reaction?: string|null,
     *     watched_at?: string|null,
     *     saved_at?: string|null,
     * }> $items
     */
    public function handle(User $user, array $items): void
    {
        DB::transaction(function () use ($user, $items): void {
            foreach ($items as $item) {
                $this->mergeItem($user, GuestLibraryItem::fromArray($item));
            }
        });
    }

    private function mergeItem(User $user, GuestLibraryItem $item): void
    {
        $existing = LibraryItem::query()->forUser($user)->where('imdb_id', $item->imdbId)->first();

        if ($existing === null) {
            $this->addItem($user, $item);

            return;
        }

        if ($item->status !== LibraryStatus::Watched) {
            return;
        }

        if ($existing->status === LibraryStatus::ToWatch) {
            $existing->update([
                'status' => LibraryStatus::Watched,
                'reaction' => $item->reaction,
                'watched_at' => $item->watchedAt,
            ]);

            return;
        }

        if ($existing->reaction === null && $item->reaction !== null) {
            $existing->update(['reaction' => $item->reaction]);
        }
    }

    /**
     * Keeps the saved date from the device, so the watchlist stays in the same order.
     */
    private function addItem(User $user, GuestLibraryItem $item): void
    {
        $newItem = new LibraryItem([
            'user_id' => $user->id,
            'imdb_id' => $item->imdbId,
            'title' => $item->title,
            'poster' => $item->poster,
            'year' => $item->year,
            'status' => $item->status,
            'reaction' => $item->reaction,
            'watched_at' => $item->watchedAt,
        ]);
        $newItem->created_at = $item->savedAt;
        $newItem->save();
    }
}

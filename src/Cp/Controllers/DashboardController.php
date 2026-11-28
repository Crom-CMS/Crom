<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\Entry;
use Crom\Content\User;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Cp\UserPreferences;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

/**
 * CP home: configurable widgets (recent, drafts, counts, create).
 */
class DashboardController
{
    public function __invoke(
        CollectionRepository $collections,
        EntryRepository $entries,
        UserPreferences $preferences,
    ): View {
        $user = Auth::guard('crom')->user();
        $prefs = $user instanceof User && $user->id()
            ? $preferences->get($user->id())
            : ['widgets' => UserPreferences::WIDGETS, 'theme' => 'system'];

        $visible = $collections->all()->filter(
            fn ($collection) => $user instanceof User && $user->can('collections.'.$collection->handle().'.view'),
        );

        $recent = collect();
        $drafts = collect();
        $counts = collect();

        if (in_array('recent', $prefs['widgets'], true) || in_array('drafts', $prefs['widgets'], true) || in_array('counts', $prefs['widgets'], true)) {
            $all = $entries->query()->orderBy('updated_at', 'desc')->limit(100)->get()
                ->filter(fn ($entry) => $user instanceof User && $user->can('collections.'.$entry->collectionHandle().'.view'));

            if (in_array('recent', $prefs['widgets'], true)) {
                $recent = $all->take(10)->values();
            }

            if (in_array('drafts', $prefs['widgets'], true)) {
                $drafts = $all->filter(fn (Entry $entry) => $entry->status() === Entry::DRAFT)->take(8)->values();
            }

            if (in_array('counts', $prefs['widgets'], true)) {
                $counts = $visible->map(function ($collection) use ($entries) {
                    $handle = $collection->handle();

                    return [
                        'collection' => $collection,
                        'total' => $entries->query()->whereCollection($handle)->count(),
                        'published' => $entries->query()->whereCollection($handle)->where('status', Entry::PUBLISHED)->count(),
                        'drafts' => $entries->query()->whereCollection($handle)->where('status', Entry::DRAFT)->count(),
                    ];
                })->values();
            }
        }

        $waitingReview = collect();

        if ($user instanceof User) {
            $waitingReview = $entries->query()->whereSite('*')->where('status', Entry::IN_REVIEW)->orderBy('updated_at', 'desc')->limit(20)->get()
                ->filter(fn (Entry $entry) => $user->can('collections.'.$entry->collectionHandle().'.publish'))
                ->values();
        }

        $addonWidgets = app(\Crom\Addon\AddonManager::class)->widgets();
        $allWidgets = array_values(array_unique([...UserPreferences::WIDGETS, ...array_keys($addonWidgets)]));

        return view('crom::cp.dashboard', [
            'collections' => $visible,
            'recent' => $recent,
            'drafts' => $drafts,
            'counts' => $counts,
            'waitingReview' => $waitingReview,
            'widgets' => $prefs['widgets'],
            'allWidgets' => $allWidgets,
            'addonWidgets' => $addonWidgets,
        ]);
    }
}

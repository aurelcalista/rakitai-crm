<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use App\Models\Prospek;
use App\Models\Kunjungan;
use App\Models\Event;
use App\Models\Target;
use App\Policies\ProspekPolicy;
use App\Policies\KunjunganPolicy;
use App\Policies\EventPolicy;
use App\Policies\TargetPolicy;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register Policies
        Gate::policy(Prospek::class, ProspekPolicy::class);
        Gate::policy(Kunjungan::class, KunjunganPolicy::class);
        Gate::policy(Event::class, EventPolicy::class);
        Gate::policy(Target::class, TargetPolicy::class);

        \Illuminate\Support\Facades\View::composer('*', function ($view) {
            if (auth()->check()) {
                $user = auth()->user();
                $role = strtolower($user->role);

                $prospekCount = 0;
                $followUpHariIni = 0;

                if ($role !== 'eo') {
                    // Scope prospek count by role
                    if ($role === 'sales') {
                        $prospekCount = \App\Models\Prospek::where(function($q) use ($user) {
                            $q->where('sales_id', $user->id)
                              ->orWhere('owner_id', $user->id);
                        })->count();
                    } elseif ($role === 'cs') {
                        $prospekCount = \App\Models\Prospek::where(function($q) use ($user) {
                            $q->where('cs_id', $user->id)
                              ->orWhere('owner_id', $user->id)
                              ->orWhere('takeover_by_id', $user->id)
                              ->orWhere(function ($pq) {
                                  $pq->where('source', \App\Models\Prospek::SOURCE_PRESENSI_SISWA)
                                     ->orWhere('source', 'Presensi Siswa')
                                     ->orWhere('source', 'like', '%presensi%');
                              });
                        })->count();
                    } elseif ($role === 'spv') {
                        $teamIds = $user->teamMemberIds();
                        $prospekCount = \App\Models\Prospek::where(function($q) use ($teamIds) {
                            $q->whereIn('sales_id', $teamIds)
                              ->orWhereIn('owner_id', $teamIds)
                              ->orWhereIn('cs_id', $teamIds);
                        })->count();
                    } elseif ($role === 'hm' && $user->wilayah_id) {
                        $hmIds = $user->hmMemberIds();
                        $prospekCount = \App\Models\Prospek::where(function($q) use ($user, $hmIds) {
                            $q->where('wilayah_id', $user->wilayah_id)
                              ->orWhereIn('sales_id', $hmIds)
                              ->orWhereIn('owner_id', $hmIds);
                        })->count();
                    } else {
                        $prospekCount = \App\Models\Prospek::count(); // Admin: all
                    }

                    // Follow up hari ini dan belum selesai
                    $followUpQuery = \App\Models\FollowUp::whereDate('next_follow_up', now()->toDateString())
                        ->whereHas('prospek', function ($q) {
                            $q->whereNotIn('status', ['LUNAS', 'DINGIN']);
                        });

                    // Scope follow-up by role
                    if ($role === 'sales') {
                        $followUpQuery->where(function($q) use ($user) {
                            $q->where('user_id', $user->id)
                              ->orWhereHas('prospek', function($pq) use ($user) {
                                  $pq->where('sales_id', $user->id)
                                     ->orWhere('owner_id', $user->id);
                              });
                        });
                    } elseif ($role === 'cs') {
                        $followUpQuery->whereHas('prospek', function($q) use ($user) {
                            $q->where('cs_id', $user->id);
                        });
                    } elseif ($role === 'spv') {
                        $teamIds = $user->teamMemberIds();
                        $followUpQuery->where(function($q) use ($teamIds) {
                            $q->whereIn('user_id', $teamIds)
                              ->orWhereHas('prospek', fn($pq) => $pq->whereIn('sales_id', $teamIds));
                        });
                    }

                    $followUpHariIni = $followUpQuery->count();
                }

                $salesEventCount = 0;
                if ($role === 'sales') {
                    $salesEventCount = \App\Models\Event::whereHas('sales', function ($q) use ($user) {
                        $q->where('users.id', $user->id);
                    })
                    ->whereIn('status', ['Scheduled', 'Rencana', 'Sedang Berjalan'])
                    ->count();
                }

                $unreadNotifications = $user->unreadNotifications;
                $rawNotifications = $user->notifications()->latest()->limit(50)->get();
                $notifications = $rawNotifications->map(function ($notif) {
                    return [
                        'id'         => $notif->id,
                        'title'      => \App\Http\Controllers\NotificationController::cleanNotificationText($notif->data['title'] ?? 'Notifikasi Baru'),
                        'message'    => \App\Http\Controllers\NotificationController::cleanNotificationText($notif->data['message'] ?? ''),
                        'time'       => $notif->created_at->diffForHumans(),
                        'created_ts' => $notif->created_at?->timestamp ?? 0,
                        'type'       => $notif->data['type'] ?? 'info',
                        'read'       => $notif->read_at !== null,
                        'link'       => $notif->data['link'] ?? $notif->data['url'] ?? '#',
                        'icon'       => '',
                    ];
                });

                $view->with([
                    'globalProspekCount'          => $prospekCount,
                    'globalFollowUpTodayCount'    => $followUpHariIni,
                    'globalSalesEventCount'       => $salesEventCount,
                    'globalUnreadNotifications'   => $unreadNotifications,
                    'globalNotifications'         => $notifications,
                ]);
            }
        });
    }
}

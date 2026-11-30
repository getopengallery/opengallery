<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('opening the notification bell', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['superadmin' => $gallery->superAdmin, 'admin' => $gallery->admin] as $who => $user) {
        $measured = recordPerformance('backend', 'notifications-bell-open', $size, $who, PerformanceProbe::livewire('/admin', $user, 'DatabaseNotifications', calls: [['method' => '__lazyLoad']]));
        expectLivewireUpdated($measured);

        $measured = recordPerformance('backend', 'notifications-bell-mark-all-read', $size, $who, PerformanceProbe::livewire('/admin', $user, 'DatabaseNotifications', calls: [['method' => 'markAllNotificationsAsRead']]));
        expectLivewireUpdated($measured);
    }
})->with(['small', 'large']);

<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BlogCommentController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

// ── Scheduled tasks via external cron ────────────────────────────────────────
// This host has no server cron / SSH, so an external cron service (e.g.
// cron-job.org) hits this secret URL hourly to send due booking reminders.
// The key falls back to a fixed secret; override it by setting CRON_SECRET in .env.
Route::get('/cron/reminders', function (\Illuminate\Http\Request $request) {
    $secret = env('CRON_SECRET', '0351818e760c54a9aab8289f1297c3024e041e77');
    abort_unless(hash_equals($secret, (string) $request->query('key')), 403);

    \Illuminate\Support\Facades\Artisan::call('bookings:send-reminders');

    return response(\Illuminate\Support\Facades\Artisan::output() ?: 'done', 200)
        ->header('Content-Type', 'text/plain');
})->name('cron.reminders');

Route::get('/service', function () {
    return view('service');
})->name('service');

// 301 redirects for old/external URLs that otherwise 404 via the blog catch-all
Route::redirect('/services', '/service', 301);
Route::redirect('/mot-testing', '/service/mot-test', 301);
Route::redirect('/car-service-centre', '/service', 301);
// Old/removed demo blog posts -> blog listing
Route::redirect('/5-must-try-recipes-for-summer', '/blogs', 301);
Route::redirect('/the-future-of-ai-in-modern-business', '/blogs', 301);
Route::redirect('/the-rise-of-remote-work', '/blogs', 301);

// Dynamic XML sitemap for search engines
Route::get('/sitemap.xml', function () {
    $locs = [
        route('home'),
        route('service'),
        route('service.mot-test'),
        route('service.full-service'),
        route('service.interim-service'),
        route('service.major-service'),
        route('service.brake-discs-and-pads'),
        route('service.brake-fluid-change'),
        route('pricing'),
        route('contact'),
        route('blog.index'),
    ];

    $urls = array_map(fn ($loc) => ['loc' => $loc, 'lastmod' => null], $locs);

    foreach (\App\Models\BlogPost::published()->latest('published_at')->get() as $post) {
        $urls[] = ['loc' => $post->url, 'lastmod' => optional($post->updated_at)->toAtomString()];
    }

    $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as $u) {
        $xml .= '  <url>' . "\n";
        $xml .= '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1) . '</loc>' . "\n";
        if (!empty($u['lastmod'])) {
            $xml .= '    <lastmod>' . $u['lastmod'] . '</lastmod>' . "\n";
        }
        $xml .= '  </url>' . "\n";
    }
    $xml .= '</urlset>';

    return response($xml, 200, ['Content-Type' => 'application/xml']);
})->name('sitemap');

Route::get('/contact', function () {
    return view('contact');
})->name('contact');
Route::post('/contact', [\App\Http\Controllers\ContactController::class, 'submit'])->name('contact.submit');

Route::get('/pricing', function () {
    return view('pricing');
})->name('pricing');

// Thank-you page shown after a booking or contact form submission (used for
// Google Ads conversion tracking — the URL contains "thank-you").
Route::get('/thank-you', function () {
    return view('thank-you');
})->name('thank-you');

// ── Public "Manage my booking" (token-protected link, no login) ──────────────
Route::get('/booking/manage/{token}', [\App\Http\Controllers\BookingManageController::class, 'edit'])->name('booking.manage');
Route::get('/booking/manage/{token}/slots', [\App\Http\Controllers\BookingManageController::class, 'slots']);
Route::post('/booking/manage/{token}', [\App\Http\Controllers\BookingManageController::class, 'update']);
Route::post('/booking/manage/{token}/cancel', [\App\Http\Controllers\BookingManageController::class, 'cancel']);

Route::get('/service/brake-discs-and-pads', function () {
    return view('services.brake-discs-and-pads');
})->name('service.brake-discs-and-pads');

Route::get('/service/brake-fluid-change', function () {
    return view('services.brake-fluid-change');
})->name('service.brake-fluid-change');

Route::get('/service/full-service', function () {
    return view('services.full-service');
})->name('service.full-service');

Route::get('/service/interim-service', function () {
    return view('services.interim-service');
})->name('service.interim-service');

Route::get('/service/major-service', function () {
    return view('services.major-service');
})->name('service.major-service');

Route::get('/service/mot-test', function () {
    return view('services.mot-test');
})->name('service.mot-test');

// Old /blogs listing consolidated into the full /blog system (301 redirect).
// Name kept so any lingering route('blogs') references still resolve.
Route::redirect('/blogs', '/blog', 301)->name('blogs');

Route::get('/dashboard', function () {
    return redirect()->route('admin.dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', function () {
        return view('admin.dashboard');
    })->name('dashboard');

    Route::resource('services', \App\Http\Controllers\Admin\ServiceController::class);
    Route::post('staff/save-wizard', [\App\Http\Controllers\Admin\StaffController::class, 'saveWizardData'])->name('staff.save-wizard');
    Route::resource('staff', \App\Http\Controllers\Admin\StaffController::class);
    Route::get('bookings/export', [\App\Http\Controllers\Admin\BookingController::class, 'export'])->name('bookings.export');
    Route::get('reports/bookings', [\App\Http\Controllers\Admin\BookingReportController::class, 'index'])->name('reports.bookings');
    Route::get('reports/bookings/export', [\App\Http\Controllers\Admin\BookingReportController::class, 'export'])->name('reports.bookings.export');
    Route::resource('bookings', \App\Http\Controllers\Admin\BookingController::class);
    Route::patch('bookings/{booking}/status', [\App\Http\Controllers\Admin\BookingController::class, 'updateStatus'])->name('bookings.update-status');
    Route::get('/availability', [\App\Http\Controllers\Admin\AvailabilityController::class, 'index'])->name('availability.index');

    // ── Mail Test (admin only) ──────────────────────────────────────────────
    // Visit /admin/mail-test?to=your@email.com to verify SMTP is working on live server
    Route::get('/mail-test', function (\Illuminate\Http\Request $request) {
        $to = $request->query('to', env('MAIL_ADMIN_ADDRESS', 'ranatb2023@gmail.com'));
        try {
            \Illuminate\Support\Facades\Mail::raw(
                'This is a test email from Simply Motoring sent at ' . now()->toDateTimeString() . '. If you received this, SMTP is working correctly.',
                function ($message) use ($to) {
                    $message->to($to)->subject('Simply Motoring — Mail Test ' . now()->toDateTimeString());
                }
            );
            return response()->json([
                'status'  => 'sent',
                'to'      => $to,
                'mailer'  => config('mail.default'),
                'host'    => config('mail.mailers.smtp.host'),
                'port'    => config('mail.mailers.smtp.port'),
                'from'    => config('mail.from.address'),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'failed',
                'to'      => $to,
                'error'   => $e->getMessage(),
                'mailer'  => config('mail.default'),
                'host'    => config('mail.mailers.smtp.host'),
                'port'    => config('mail.mailers.smtp.port'),
                'from'    => config('mail.from.address'),
            ], 500);
        }
    })->name('mail.test');
    Route::get('/google-reviews', [\App\Http\Controllers\Admin\GoogleReviewsController::class, 'index'])->name('google-reviews.index');

    // Blog Management Routes
    Route::prefix('blog')->name('blog.')->group(function () {
        // Posts
        Route::resource('posts', \App\Http\Controllers\Admin\BlogPostController::class);
        Route::post('posts/bulk-action', [\App\Http\Controllers\Admin\BlogPostController::class, 'bulkAction'])
            ->name('posts.bulk-action');

        // Categories
        Route::post('categories/bulk-action', [\App\Http\Controllers\Admin\BlogCategoryController::class, 'bulkAction'])
            ->name('categories.bulk-action');
        Route::resource('categories', \App\Http\Controllers\Admin\BlogCategoryController::class);


        // Tags
        Route::post('tags/bulk-action', [\App\Http\Controllers\Admin\BlogTagController::class, 'bulkAction'])
            ->name('tags.bulk-action');
        Route::resource('tags', \App\Http\Controllers\Admin\BlogTagController::class);
        Route::post('tags/sync-usage', [\App\Http\Controllers\Admin\BlogTagController::class, 'syncUsageCounts'])
            ->name('tags.sync-usage');
        Route::post('tags/delete-unused', [\App\Http\Controllers\Admin\BlogTagController::class, 'deleteUnused'])
            ->name('tags.delete-unused');

        // Comments
        Route::get('comments', [\App\Http\Controllers\Admin\BlogCommentController::class, 'index'])
            ->name('comments.index');
        Route::get('comments/{comment}', [\App\Http\Controllers\Admin\BlogCommentController::class, 'show'])
            ->name('comments.show');
        Route::post('comments/{comment}/approve', [\App\Http\Controllers\Admin\BlogCommentController::class, 'approve'])
            ->name('comments.approve');
        Route::post('comments/{comment}/spam', [\App\Http\Controllers\Admin\BlogCommentController::class, 'spam'])
            ->name('comments.spam');
        Route::post('comments/{comment}/trash', [\App\Http\Controllers\Admin\BlogCommentController::class, 'trash'])
            ->name('comments.trash');
        Route::post('comments/{comment}/restore', [\App\Http\Controllers\Admin\BlogCommentController::class, 'restore'])
            ->name('comments.restore');
        Route::delete('comments/{comment}', [\App\Http\Controllers\Admin\BlogCommentController::class, 'destroy'])
            ->name('comments.destroy');
        Route::post('comments/{comment}/unflag', [\App\Http\Controllers\Admin\BlogCommentController::class, 'unflag'])
            ->name('comments.unflag');
        Route::post('comments/bulk-action', [\App\Http\Controllers\Admin\BlogCommentController::class, 'bulkAction'])
            ->name('comments.bulk-action');
        Route::delete('comments/empty-trash', [\App\Http\Controllers\Admin\BlogCommentController::class, 'emptyTrash'])
            ->name('comments.empty-trash');
        Route::delete('comments/delete-spam', [\App\Http\Controllers\Admin\BlogCommentController::class, 'deleteSpam'])
            ->name('comments.delete-spam');
    });
});


require __DIR__ . '/auth.php';

// --- API Routes (Consumed by Admin JS) ---

Route::middleware(['auth', 'verified'])->group(function () {
    Route::prefix('api/admin')->group(function () {
        Route::get('services', [\App\Http\Controllers\Api\Admin\ServicesController::class, 'index']);
        Route::post('services', [\App\Http\Controllers\Api\Admin\ServicesController::class, 'store']);
        Route::delete('services', [\App\Http\Controllers\Api\Admin\ServicesController::class, 'destroy']);

        Route::get('staff', [\App\Http\Controllers\Api\Admin\StaffController::class, 'index']);
        Route::post('staff', [\App\Http\Controllers\Api\Admin\StaffController::class, 'store']);
        Route::delete('staff', [\App\Http\Controllers\Api\Admin\StaffController::class, 'destroy']);

        Route::post('schedules', [\App\Http\Controllers\Api\Admin\ScheduleController::class, 'store']);
        Route::delete('schedules', [\App\Http\Controllers\Api\Admin\ScheduleController::class, 'destroy']);

        Route::get('settings', [\App\Http\Controllers\Api\Admin\SettingsController::class, 'index']); // Aggregate
        Route::post('settings', [\App\Http\Controllers\Api\Admin\SettingsController::class, 'store']); // Save Avail

        Route::get('holidays', [\App\Http\Controllers\Api\Admin\HolidayController::class, 'index']);
        Route::post('holidays', [\App\Http\Controllers\Api\Admin\HolidayController::class, 'store']);
        Route::delete('holidays', [\App\Http\Controllers\Api\Admin\HolidayController::class, 'destroy']);

        // Missing Routes (Mock/Simple)
        Route::get('timezone', [\App\Http\Controllers\Api\Admin\SettingsController::class, 'getTimezone']);
        Route::post('timezone', [\App\Http\Controllers\Api\Admin\SettingsController::class, 'storeTimezone']);

        Route::get('google/calendars', [\App\Http\Controllers\Api\Admin\GoogleCalendarController::class, 'getCalendars']);
        Route::get('google/settings', [\App\Http\Controllers\Api\Admin\GoogleCalendarController::class, 'settings']);
        Route::post('google/settings', [\App\Http\Controllers\Api\Admin\GoogleCalendarController::class, 'settings']);

        Route::get('general-settings', function () {
            return response()->json(['business_name' => config('app.name')]);
        });
        Route::post('general-settings', function () {
            return response()->json(['success' => true]);
        });
        Route::get('meeting-limits', function () {
            $setting = \App\Models\Setting::where('key', 'meeting_limits')->first();
            $limits = $setting ? json_decode($setting->value, true) : [];
            return response()->json($limits);
        });
        Route::post('meeting-limits', function (\Illuminate\Http\Request $request) {
            $limits = $request->input('limits', []); // Expects array of { limit, unit }
            \App\Models\Setting::updateOrCreate(
                ['key' => 'meeting_limits'],
                ['value' => json_encode($limits)]
            );
            return response()->json(['success' => true]);
        });

        Route::get('google/holidays', [\App\Http\Controllers\Api\Admin\GoogleCalendarController::class, 'getHolidays']);

        Route::post('holidays/country', function (\Illuminate\Http\Request $request) {
            $country = $request->input('country', 'other');
            \App\Models\Setting::updateOrCreate(
                ['key' => 'holidays_country'],
                ['value' => $country]
            );
            return response()->json(['success' => true, 'country' => $country]);
        });
        Route::get('holidays/country', function () {
            $setting = \App\Models\Setting::where('key', 'holidays_country')->first();
            return response()->json(['country' => $setting ? $setting->value : 'other']);
        });

        Route::get('auth/google/connect', [\App\Http\Controllers\Api\Admin\GoogleCalendarController::class, 'connect']);
        Route::get('auth/google/callback', [\App\Http\Controllers\Api\Admin\GoogleCalendarController::class, 'callback']);
        Route::delete('auth/google/disconnect', [\App\Http\Controllers\Api\Admin\GoogleCalendarController::class, 'disconnect']);

        // Social Media / Google Reviews
        Route::get('google-reviews/search', [\App\Http\Controllers\Admin\GoogleReviewsController::class, 'search']);
        Route::post('google-reviews/save', [\App\Http\Controllers\Admin\GoogleReviewsController::class, 'save']);

        Route::post('assign/staff-services', function () {
            return response()->json(['success' => true]);
        });
        Route::post('assign/schedule-services', [\App\Http\Controllers\Api\Admin\SettingsController::class, 'assignServices']);
    });
});

// --- Blog Routes ---
Route::prefix('blog')->name('blog.')->group(function () {
    // Main blog listing
    Route::get('/', [BlogController::class, 'index'])->name('index');

    // Search
    Route::get('/search', [BlogController::class, 'search'])->name('search');

    // Category archive
    Route::get('/category/{category}', [BlogController::class, 'category'])->name('category');

    // Tag archive
    Route::get('/tag/{tag}', [BlogController::class, 'tag'])->name('tag');

    // Single post with category (Legacy/Alternate)
    Route::get('/{category}/{post}', [BlogController::class, 'show'])->name('show');
});

// Single post (Root URL)
Route::get('/{post}', [BlogController::class, 'post'])->name('blog.post');

// --- Blog Comment Routes ---
Route::prefix('blog')->name('blog.comments.')->group(function () {
    // Submit comment
    Route::post('/{post}/comments', [BlogCommentController::class, 'store'])->name('store');

    // Like/Dislike comments (AJAX)
    Route::post('/comments/{comment}/like', [BlogCommentController::class, 'like'])->name('like');
    Route::post('/comments/{comment}/dislike', [BlogCommentController::class, 'dislike'])->name('dislike');

    // Flag comment (AJAX)
    Route::post('/comments/{comment}/flag', [BlogCommentController::class, 'flag'])->name('flag');

    // Delete own comment (authenticated users)
    Route::delete('/comments/{comment}', [BlogCommentController::class, 'destroy'])
        ->middleware('auth')
        ->name('destroy');
});

// --- Blog Share Tracking (AJAX) ---
Route::post('/blog/{post}/share', [BlogController::class, 'share'])->name('blog.share');

Route::get('/api/reviews', [\App\Http\Controllers\Admin\GoogleReviewsController::class, 'getReviews']);

// --- Public Booking API ---
Route::prefix('api/booking')->group(function () {
    Route::get('services',     [\App\Http\Controllers\BookingController::class, 'services']);
    Route::get('closed-dates', [\App\Http\Controllers\BookingController::class, 'closedDates']);
    Route::get('slots',        [\App\Http\Controllers\BookingController::class, 'slots']);
    Route::post('store',       [\App\Http\Controllers\BookingController::class, 'store']);
});



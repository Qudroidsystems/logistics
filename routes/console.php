<?php

use Illuminate\Support\Facades\Schedule;

/*
| Scheduler — needs ONE cron job running every minute:
|   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
*/

// Keep a year of platform activity.
Schedule::command('activity:prune --days=365')->dailyAt('02:30');

// Keep two years of data changes (who changed what).
Schedule::command('audit:prune --days=730')->dailyAt('02:40');

// Housekeeping for old in-app notifications.
Schedule::command('app:cleanup-old-notifications')->dailyAt('03:15');

// Database backup: the command checks the admin's schedule and runs when due.
Schedule::command('backup:run')->everyFifteenMinutes()->withoutOverlapping(30);

// Pull module feature flags from the remote control portal (only if auto-pull is on).
Schedule::command('features:pull')->hourly()->withoutOverlapping(10);

// Queued jobs on hosts without a permanent queue worker.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(5);

// Logistics: keep time partitions ahead of the data, and drop expired raw GPS points.
Schedule::command('partitions:maintain')->dailyAt('01:10')->withoutOverlapping(30);

// Marketplace: release escrow once the customer's confirmation window has passed with no objection.
Schedule::command('escrow:auto-release')->everyFiveMinutes()->withoutOverlapping(10);

// Marketplace: weekly provider statements, and housekeeping for agreements nobody paid.
Schedule::command('settlements:generate')->weeklyOn(1, '03:00')->withoutOverlapping(60);
Schedule::command('agreements:expire-unpaid')->hourly()->withoutOverlapping(10);

// Business accounts: bill last month's finished deliveries on the 1st.
Schedule::command('invoices:monthly')->monthlyOn(1, '06:00')->withoutOverlapping(60);

// Partner stores: last month's statement (parcels, earned, paid, still owed) on the 1st.
Schedule::command('dropoff:statements')->monthlyOn(1, '06:30')->withoutOverlapping(60);

// Providers: refresh ratings, completion and dispute rates, score and tier every night.
Schedule::command('providers:refresh-scores')->dailyAt('04:00')->withoutOverlapping(30);

// Payments: confirm online payments whose webhook never arrived.
Schedule::command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping(10);

// Bookings for later: offer them to drivers shortly before the customer's pickup time.
Schedule::command('dispatch:scheduled')->everyMinute()->withoutOverlapping(5);

// Cash on delivery: tell providers when a rider has held collected cash past the hand-in time.
Schedule::command('cod:flag-overdue')->hourly()->withoutOverlapping(10);

// Accounting: send yesterday's wallet journal to each provider's QuickBooks or Xero.
Schedule::command('accounting:sync')->dailyAt('02:30')->withoutOverlapping(60);

// Marketing: send campaigns in batches, and ask for Google reviews after finished deliveries.
Schedule::command('campaigns:send')->everyMinute()->withoutOverlapping(10);
Schedule::command('reviews:send')->everyTenMinutes()->withoutOverlapping(10);

// Insurance, roadworthiness, servicing and driver documents coming due (30 days, 7 days, on the day, once overdue).
Schedule::command('fleet:reminders')->dailyAt('07:10')->withoutOverlapping(30);

// Interac e-Transfers that never arrived within the hold time (Payment Gateways > Interac e-Transfer).
Schedule::command('etransfer:expire')->hourly()->withoutOverlapping(10);

// Business plans: take next month's fee from the wallet, or mark the plan past due.
Schedule::command('subscriptions:renew')->hourly()->withoutOverlapping(10);

// Watches the other scheduled commands and the queue; tells staff when something stops (Ops > System).
Schedule::command('system:watch')->everyTenMinutes()->withoutOverlapping(10);

// Security: app sign-ins not used for 60 days (APP_TOKEN_IDLE_DAYS) are removed.
Schedule::command('tokens:prune-idle')->dailyAt('03:50');

// Price checks that were never booked are removed a week after they expire.
Schedule::command('quotes:prune')->dailyAt('04:10');

// Error reports not seen for 30 days are forgotten (Ops > System).
Schedule::call(fn () => app(\App\Modules\System\ErrorReports::class)->prune())->name('errors:prune')->dailyAt('04:20')->withoutOverlapping();

// Privacy: documents from declined driver applications go after 90 days.
Schedule::call(fn () => app(\App\Modules\Drivers\DriverApplicationService::class)->pruneDeclined())->name('drivers:prune-declined')->dailyAt('03:40')->withoutOverlapping();

// Recurring deliveries: book the trips coming up in the next day.
// Demand forecast for the next 7 days (Ops > Demand forecast), every night.
Schedule::call(fn () => app(\App\Modules\Insights\DemandForecast::class)->run())->name('forecast:run')->dailyAt('03:30')->withoutOverlapping(30);

// Driver rewards: progress from finished jobs and bonuses paid, every hour.
Schedule::call(fn () => app(\App\Modules\Drivers\RewardsService::class)->run())->name('rewards:run')->hourlyAt(20)->withoutOverlapping(30);

// Drivers: last week's earnings statement, Monday morning.
Schedule::call(fn () => app(\App\Modules\Drivers\DriverStatements::class)->sendLastWeek())->name('drivers:weekly-statements')->weeklyOn(1, '07:30')->withoutOverlapping(30);

// Parcels kept in paid storage at a partner store go out for delivery when their time is up.
Schedule::call(fn () => app(\App\Modules\DropOff\DropOffService::class)->releaseDue())->name('storage:release')->everyFifteenMinutes()->withoutOverlapping(10);
Schedule::command('recurring:run')->everyFifteenMinutes()->withoutOverlapping(15);

// Warehouse stock held for bookings that were cancelled or never paid goes back on sale.
Schedule::call(fn () => app(\App\Modules\Warehouse\InventoryService::class)->releaseStale())->name('stock:release')->everyFifteenMinutes()->withoutOverlapping(10);

// Delivery time prediction: learn how real trips compare with road time, per city, vehicle and time of week.
Schedule::call(fn () => app(\App\Modules\Eta\EtaLearner::class)->learn())->name('eta:learn')->dailyAt('03:45')->withoutOverlapping(30);

// Learning from your own data: who accepts offers, how price affects winning, and unusual patterns for risk review.
Schedule::call(fn () => app(\App\Modules\Insights\Learning\DispatchLearner::class)->train())->name('learn:dispatch')->dailyAt('04:00')->withoutOverlapping(60);
Schedule::call(fn () => app(\App\Modules\Insights\Learning\PriceLearner::class)->train())->name('learn:pricing')->dailyAt('04:10')->withoutOverlapping(60);
Schedule::call(fn () => app(\App\Modules\Insights\Learning\AnomalyScanner::class)->scan())->name('risk:scan')->dailyAt('04:20')->withoutOverlapping(60);

// Background checks that run out within 30 days or today: tell the staff who approve drivers.
Schedule::call(fn () => app(\App\Modules\Verification\BackgroundChecks\BackgroundCheckService::class)->renewals())->name('background-checks:renewals')->dailyAt('08:05');

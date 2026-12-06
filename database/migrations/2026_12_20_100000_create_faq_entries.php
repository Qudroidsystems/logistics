<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The public FAQ (/faq), edited in Ops > FAQ; the help assistant answers from it too. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faq_entries', function (Blueprint $table) {
            $table->id();
            $table->string('category', 60);
            $table->string('question', 200);
            $table->text('answer');
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('published')->default(true);
            $table->timestampsTz();
        });
        // A starter set; staff edit it in Ops > FAQ.
        $rows = [
            ['Booking', 'How do I get a price?', 'Enter the pickup and drop-off addresses, the size of the item and the vehicle on our homepage. The price, worked out from the road distance, shows straight away and is held for 10 minutes.'],
            ['Booking', 'How fast is same-day delivery?', 'Same-day deliveries are usually picked up within the hour and delivered within about 2 hours, depending on distance and traffic.'],
            ['Booking', 'Can I schedule a delivery or repeat it every week?', 'Yes. Choose "Scheduled" and pick a time, or set up a recurring delivery in your account (every day, weekdays or chosen days).'],
            ['Booking', 'Do I need an account to book?', 'No. Enter your name, email and phone when you book; we create your account and email you a link to choose a password.'],
            ['Booking', 'Can you pick up furniture or something I bought on Facebook Marketplace or Kijiji?', 'Yes. Choose the "Furniture & appliances" or "Marketplace pickup" service, pick a van, and add the seller\'s contact and any notes for the driver.'],
            ['Sending', 'What can\'t I send?', 'We don\'t carry anything illegal or dangerous (weapons, explosives, flammable liquids, drugs), live animals, cash or items of exceptional value. Partner stores don\'t accept groceries, furniture or liquids.'],
            ['Sending', 'How do I send a fragile item?', 'Tick "Fragile" when you book. The driver is told and handles it with extra care; pack it well so it survives normal handling.'],
            ['Drop-off stores', 'How does drop-off at a partner store work?', 'Book and pay online, choose "I\'ll drop it at a store", then bring the package to the store you picked. The store scans it in and a driver collects it from there.'],
            ['Payment', 'How can I pay?', 'By card online, or by Interac e-Transfer where offered. Drivers don\'t collect cash: every delivery is paid before pickup.'],
            ['Payment', 'Can I get a refund?', 'If we cancel, or a delivery fails because of us, you get your money back to your card or wallet. Ask from the order\'s "Get help" button.'],
            ['Tracking', 'How do I track my order?', 'Enter your tracking code on the Track a delivery page, or open the link in your confirmation text or email. You see the driver on the map and the arrival time.'],
            ['Tracking', 'How do I know it was delivered?', 'The driver records proof of delivery (a photo, the receiver\'s name or signature). You get a message and can see it on your order.'],
            ['Business', 'Do you have plans for businesses?', 'Yes: monthly plans include a set number of deliveries, priority dispatch and monthly invoices. See Business plans.'],
            ['Account', 'How do I delete my account?', 'In the app, Account > Delete account, or on the website at /delete-account.'],
        ];
        foreach ($rows as $i => [$cat, $q, $a]) {
            DB::table('faq_entries')->insert(['category' => $cat, 'question' => $q, 'answer' => $a, 'position' => $i * 10, 'published' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('faq_entries');
    }
};

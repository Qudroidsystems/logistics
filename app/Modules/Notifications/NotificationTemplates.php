<?php

namespace App\Modules\Notifications;

/**
 * Every message the platform sends on its own. Placeholders in {braces} are filled by NotificationService::render().
 * `email` => true also sends an email; everything is always stored in-app so the user sees it in the notification list.
 */
class NotificationTemplates
{
    public const ALL = [
        // ---- provider onboarding
        'provider.approved' => ['title' => 'You are approved', 'body' => '{name} is now active and listed. Customers can send you requests.', 'email' => true],
        'provider.changes_requested' => ['title' => 'Changes needed on your application', 'body' => 'Our team asked for changes: {note}', 'email' => true],
        'provider.rejected' => ['title' => 'Application not approved', 'body' => 'We could not approve {name}. {note}', 'email' => true],
        'provider.suspended' => ['title' => 'Your account is suspended', 'body' => '{name} has been taken out of the directory. {note}', 'email' => true],
        'provider.reinstated' => ['title' => 'Your account is active again', 'body' => '{name} is back in the directory.', 'email' => true],

        // ---- merchants
        'merchant.signed_up' => ['title' => 'New shop signed up: {merchant}', 'body' => '{merchant} set up a merchant account (expected orders a month: {volume}). Check it and verify it in Ops > Merchants so it can book live deliveries.', 'email' => true],
        'merchant.live_key_requested' => ['title' => 'Live key requested', 'body' => '{merchant} has asked for a live API key. Review the request on the merchant page.', 'email' => false],
        'merchant.live_key_decided' => ['title' => 'Your live key request', 'body' => '{message}', 'email' => true],

        // ---- negotiation
        'request.invited' => ['title' => 'New request for you', 'body' => 'A customer posted a {type} request. Send your offer before it expires.', 'email' => false],
        'offer.received' => ['title' => 'New offer', 'body' => '{provider} offered {amount} for your request.', 'email' => false],
        'offer.counter_to_provider' => ['title' => 'Customer countered', 'body' => 'The customer proposed {amount}. Accept or reply.', 'email' => false],
        'offer.counter_to_customer' => ['title' => 'Provider countered', 'body' => '{provider} proposed {amount}. Accept or reply.', 'email' => false],

        // ---- delivery lifecycle (customer side)
        'delivery.jobs_assigned' => ['title' => '{count} new jobs for you', 'body' => 'You have been given {count} jobs from the same pickup: {orders}. Collect them together.', 'email' => false],
        'delivery.job_assigned' => ['title' => 'New job for you', 'body' => 'You have been given order {order}. Open it for the pickup details.', 'email' => false],
        'delivery.job_updated' => ['title' => 'Job details changed', 'body' => 'Dispatch updated the details of order {order}. Open it to see the new address or instructions.', 'email' => false],
        'delivery.driver_issue' => ['title' => 'Driver reported a problem', 'body' => 'On order {order}: {reason}. Open the job to decide what to do.', 'email' => true],
        'delivery.dispatch_message' => ['title' => 'Message from {name}', 'body' => 'On order {order}: {message}', 'email' => false],
        'fleet.reminder' => ['title' => '{item}: {whose}', 'body' => '{item} for {whose} {when}.', 'email' => true],
        'driver.application_approved' => ['title' => 'Welcome to the {fleet} fleet', 'body' => 'Your application to drive is approved. Install the driver app and sign in with this email to start taking deliveries.', 'email' => true],
        'support.new' => ['title' => 'New help request {number}', 'body' => '{subject}', 'email' => false],
        'support.customer_replied' => ['title' => 'Customer replied on {number}', 'body' => '{subject}', 'email' => false],
        'support.reply' => ['title' => 'We replied to your request {number}', 'body' => '{subject}. Open it to read our answer.', 'email' => true],
        'system.problem' => ['title' => 'Background work needs attention', 'body' => '{problems} Open Ops > System for details.', 'email' => true],
        'recurring.needs_payment' => ['title' => 'Pay for your {name} delivery', 'body' => 'We booked {name} for {when}, but your wallet did not have {amount}. Pay now so a driver is sent.', 'email' => true],
        'recurring.paused' => ['title' => 'Your {name} schedule is paused', 'body' => 'We could not book {name} three times in a row, so we paused it. Check the addresses and start it again from Recurring deliveries.', 'email' => true],
        'subscription.started' => ['title' => 'Your {plan} plan has started', 'body' => 'We took {amount} from your wallet. You have {included} deliveries this month.', 'email' => true],
        'subscription.renewed' => ['title' => 'Your {plan} plan renewed', 'body' => 'We took {amount} from your wallet for another month: {included} deliveries.', 'email' => true],
        'subscription.past_due' => ['title' => 'We could not renew your {plan} plan', 'body' => 'Your wallet did not have {amount}. Top it up and press "Pay now" on your plan page. Until then deliveries are charged at the normal price.', 'email' => true],
        'subscription.cancelled' => ['title' => 'Your {plan} plan has ended', 'body' => 'Your business plan has ended. You can start a new one any time.', 'email' => true],
        'dropoff.bring_parcel' => ['title' => 'Take your parcel to the store', 'body' => 'Order {order} is booked. Take the parcel to {store}, {address} ({hours}) and give them code {code}. A driver collects it from there.', 'email' => true],
        'subscription.card_declined' => ['title' => 'Your card was declined', 'body' => 'We tried to top up your wallet from {card} for your plan renewal, but the card was declined. Top up your wallet or update your card to keep your plan.', 'email' => true],
        'dropoff.stored' => ['title' => 'Your parcel is in storage', 'body' => 'The store has your parcel {code} and keeps it until {until}; then it goes out for delivery. Want it sooner? Open the order and tap "Deliver now".', 'email' => true],
        'inventory.low_stock' => ['title' => 'Running low: {name}', 'body' => 'Only {available} of {sku} ({name}) left to sell. Send more stock to the warehouse.', 'email' => true],
        'crossborder.at_hub' => ['title' => 'Your parcel is at our export hub', 'body' => 'Order {order} reached our export hub. We prepare it for customs and send it on; we will tell you when it leaves.', 'email' => true],
        'crossborder.update' => ['title' => '{stage}: order {order}', 'body' => 'Your parcel to {country}: {stage}. {note} {tracking}', 'email' => true],
        'driver.background_check_due' => ['title' => 'Background check to renew: {name}', 'body' => "{name}'s background check is valid until {date}. Run a new one in Ops > Background checks.", 'email' => true],
        'driver.reward' => ['title' => 'Bonus earned: {amount}', 'body' => 'You earned {amount} from "{name}". It is in your wallet.', 'email' => false],
        'driver.weekly_statement' => ['title' => 'Your week: {earned}', 'body' => '{week}: {jobs} job(s) finished, {earned} earned. Wallet now {wallet}. Open your statement for the details.', 'email' => true],
        'dropoff.statement' => ['title' => 'Your {month} statement', 'body' => '{store}: {parcels} parcel(s) handed to drivers in {month}, earning {earned}. Paid to you that month: {paid}. Still owed today: {owed}.', 'email' => true],
        'dropoff.received_customer' => ['title' => 'The store has your parcel', 'body' => 'Your parcel for order {order} is at the store. A driver is on the way to collect it.', 'email' => false],
        'partner.approved' => ['title' => 'Your store is approved', 'body' => '{store} is now a drop-off point. Sign in and open the counter screen to receive parcels: {link}', 'email' => true],
        'payment.etransfer_instructions' => ['title' => 'Send your e-Transfer', 'body' => 'Send {amount} by Interac e-Transfer to {email} and put {reference} in the message. We hold your booking for {hours} hours.', 'email' => true],
        'payment.etransfer_rejected' => ['title' => 'We could not match your e-Transfer', 'body' => 'Your e-Transfer of {amount} could not be matched: {reason}. Contact us if you already sent it.', 'email' => true],
        'payment.etransfer_to_wallet' => ['title' => 'e-Transfer added to your wallet', 'body' => 'Your e-Transfer of {amount} arrived after the booking had closed, so it is in your wallet. Use it for your next delivery or withdraw it.', 'email' => true],
        'payment.etransfer_expired' => ['title' => 'Booking closed: no e-Transfer received', 'body' => 'We did not receive your e-Transfer of {amount} (reference {reference}) in time, so the booking was closed. If you sent it, contact us and we will add it to your wallet.', 'email' => true],
        'driver.speeding' => ['title' => 'Driver speeding', 'body' => '{name} was doing {speed} km/h (your limit is {limit} km/h). See them on the live fleet map.', 'email' => false],
        'delivery.driver_released' => ['title' => 'Driver handed a job back', 'body' => 'Order {order} needs a new driver ({reason}). Assign someone from the job page.', 'email' => true],
        'delivery.failed_customer' => ['title' => 'We could not deliver', 'body' => 'Delivery of order {order} did not go through because the receiver could not be reached. Your payment has been settled under the agreement you accepted; open the order to see the details.', 'email' => true],
        'delivery.failed_provider' => ['title' => 'Delivery failed', 'body' => 'Order {order} could not be delivered: the receiver was not reachable. The agreement terms have been applied.', 'email' => false],
        'delivery.returned_customer' => ['title' => 'Parcel returned', 'body' => 'The parcel for order {order} has been taken back to the pickup address.', 'email' => false],
        'delivery.at_pickup_point_customer' => ['title' => 'Waiting at the pickup point', 'body' => 'The parcel for order {order} has reached the pickup point. The receiver has been texted a code to collect it.', 'email' => false],
        'delivery.returned_provider' => ['title' => 'Parcel returned', 'body' => 'The driver has returned the parcel for order {order} to the pickup address.', 'email' => false],
        'delivery.assigned' => ['title' => 'Rider assigned', 'body' => 'Your order {order} has a rider and is on its way to pickup.', 'email' => false],
        'delivery.approaching' => ['title' => 'Your rider is close', 'body' => 'The rider for {order} is {when} from {place}.', 'email' => false],
        'delivery.delayed_traffic' => ['title' => 'Traffic is slowing your rider', 'body' => 'The rider for {order} is held up in traffic. Now expected at {place} in {when}.', 'email' => false],
        'dispatch.traffic_delay' => ['title' => 'Traffic delay: {order}', 'body' => '{order} is held up in traffic: now {when} from {place}. Check the driver\'s next jobs.', 'email' => false],
        'dispatch.delay' => ['title' => 'Running late: {order}', 'body' => '{order} is running late: now {when} from {place}.', 'email' => false],
        'delivery.delayed' => ['title' => 'Your rider is running late', 'body' => 'The rider for {order} is held up. Now expected at {place} in {when}.', 'email' => false],
        'driver.receiver_replied' => ['title' => 'The receiver replied', 'body' => 'Order {order}: {reply}', 'email' => false],
        'delivery.arrived' => ['title' => 'Rider has arrived', 'body' => 'The rider for {order} has arrived.', 'email' => false],
        'delivery.picked_up' => ['title' => 'Order picked up', 'body' => 'Order {order} is on its way. You can follow it live.', 'email' => false],
        'cod.collected' => ['title' => 'Cash collected', 'body' => 'The rider collected {amount} for order {order}. It will be paid to you by {provider}.', 'email' => false],
        'cod.paid' => ['title' => 'Cash on delivery paid', 'body' => '{provider} paid you {amount} for {count} delivery(ies). Reference: {reference}.', 'email' => true],
        'cod.overdue' => ['title' => 'Cash not handed in', 'body' => '{rider} has held {amount} of cash on delivery for over a day.', 'email' => false],
        'delivery.delivered' => ['title' => 'Delivered - please confirm', 'body' => 'Order {order} was delivered. Confirm to pay the provider, or report a problem.', 'email' => true],
        'delivery.dispute_resolved_customer' => ['title' => 'Dispute decided', 'body' => 'Our team has decided the dispute on order {order}.', 'email' => true],
        'delivery.cancelled_customer' => ['title' => 'Order cancelled', 'body' => 'Order {order} was cancelled. Any refund is on its way to your wallet.', 'email' => true],

        // ---- delivery lifecycle (provider side)
        'delivery.created_provider' => ['title' => 'New paid job', 'body' => 'Order {order} is paid and in escrow. It is ready to dispatch.', 'email' => true],
        'delivery.delivered_provider' => ['title' => 'Delivery completed', 'body' => 'Order {order} was delivered. Payment is released when the customer confirms, or automatically after the confirmation window.', 'email' => false],
        'delivery.confirmed_provider' => ['title' => 'Customer confirmed', 'body' => 'Order {order} was confirmed. Your earnings are in your wallet.', 'email' => true],
        'delivery.disputed_provider' => ['title' => 'Delivery disputed', 'body' => 'The customer reported a problem with order {order}. The payment is held until staff decide.', 'email' => true],
        'delivery.dispute_resolved_provider' => ['title' => 'Dispute decided', 'body' => 'Our team has decided the dispute on order {order}.', 'email' => true],
        'delivery.exception_provider' => ['title' => 'Driver needs an exception', 'body' => 'On order {order} the driver cannot provide: {proof}. Approve or decline it on the job page.', 'email' => false],
        'delivery.cancelled_provider' => ['title' => 'Order cancelled', 'body' => 'Order {order} was cancelled.', 'email' => true],

        // ---- money
        'payout.processing' => ['title' => 'Payout on its way', 'body' => 'Your payout of {amount} was approved and is being sent.', 'email' => false],
        'referral.rewarded' => ['title' => 'You earned a referral credit', 'body' => '{friend} finished their first delivery, so {amount} is now in your wallet.', 'email' => true],
        'review.request' => ['title' => 'How did we do?', 'body' => 'Thanks for using {provider}. Would you leave a quick Google review? {link}', 'email' => true],
        'loyalty.earned' => ['title' => 'Points earned', 'body' => 'You earned {points} loyalty points. You now have {balance}.', 'email' => false],
        'payout.paid' => ['title' => 'Payout sent', 'body' => '{amount} has been sent to your bank account.', 'email' => true],
        'payout.failed' => ['title' => 'Payout failed', 'body' => 'Your payout of {amount} could not be completed. The money is back in your wallet. {note}', 'email' => true],

        // ---- teams
        'team.invited' => ['title' => 'Team invitation', 'body' => '{provider} invited you to join as {role}.', 'email' => false],
        'team.joined' => ['title' => 'New team member', 'body' => '{name} joined your team as {role}.', 'email' => false],

        // ---- ratings
        'rating.received' => ['title' => 'New rating', 'body' => 'You received {score} out of 5 for order {order}.', 'email' => false],
    ];
}

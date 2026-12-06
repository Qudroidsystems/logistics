<?php

namespace App\Modules\Notifications;

/**
 * French wording for the messages customers receive. Used when the customer's language is French (users.locale = 'fr').
 * Keys and {placeholders} match NotificationTemplates::ALL; anything missing here falls back to English.
 */
class NotificationTemplatesFr
{
    public const ALL = [
        'inventory.low_stock' => ['title' => 'Stock bas : {name}', 'body' => "Il ne reste que {available} unités de {sku} ({name}) à vendre. Envoyez du stock à l'entrepôt."],
        'crossborder.at_hub' => ['title' => "Votre colis est à notre centre d'export", 'body' => "La commande {order} est arrivée à notre centre d'export. Nous la préparons pour la douane ; nous vous préviendrons à son départ."],
        'crossborder.update' => ['title' => '{stage} : commande {order}', 'body' => 'Votre colis pour {country} : {stage}. {note} {tracking}'],
        'delivery.failed_customer' => ['title' => 'Livraison impossible', 'body' => "La livraison de la commande {order} n'a pas abouti, car le destinataire était injoignable. Votre paiement a été réglé selon les conditions acceptées ; ouvrez la commande pour voir le détail."],
        'delivery.returned_customer' => ['title' => 'Colis retourné', 'body' => "Le colis de la commande {order} a été rapporté à l'adresse de collecte."],
        'delivery.at_pickup_point_customer' => ['title' => 'En attente au point de retrait', 'body' => 'Le colis de la commande {order} est arrivé au point de retrait. Le destinataire a reçu un code par SMS pour le récupérer.'],
        'delivery.assigned' => ['title' => 'Livreur assigné', 'body' => 'Votre commande {order} a un livreur, qui se rend à la collecte.'],
        'delivery.approaching' => ['title' => 'Votre livreur approche', 'body' => 'Le livreur de {order} est à {when} de {place}.'],
        'delivery.delayed_traffic' => ['title' => 'Votre livreur est ralenti par la circulation', 'body' => 'Le livreur de {order} est pris dans la circulation. Arrivée prévue à {place} dans {when}.'],
        'delivery.delayed' => ['title' => 'Votre livreur a du retard', 'body' => 'Le livreur de {order} est retardé. Arrivée prévue à {place} dans {when}.'],
        'delivery.arrived' => ['title' => 'Le livreur est arrivé', 'body' => 'Le livreur de {order} est arrivé.'],
        'delivery.picked_up' => ['title' => 'Commande récupérée', 'body' => 'La commande {order} est en route. Suivez-la en direct.'],
        'delivery.delivered' => ['title' => 'Livré : merci de confirmer', 'body' => 'La commande {order} a été livrée. Confirmez pour payer le prestataire, ou signalez un problème.'],
        'delivery.dispute_resolved_customer' => ['title' => 'Litige tranché', 'body' => 'Notre équipe a tranché le litige sur la commande {order}.'],
        'delivery.cancelled_customer' => ['title' => 'Commande annulée', 'body' => 'La commande {order} a été annulée. Tout remboursement est en cours vers votre portefeuille.'],
        'support.reply' => ['title' => 'Nous avons répondu à votre demande {number}', 'body' => '{subject}. Ouvrez-la pour lire notre réponse.'],
        'recurring.needs_payment' => ['title' => 'Payez votre livraison {name}', 'body' => "Nous avons réservé {name} pour {when}, mais votre portefeuille n'avait pas {amount}. Payez maintenant pour qu'un livreur soit envoyé."],
        'recurring.paused' => ['title' => 'Votre programme {name} est en pause', 'body' => "Nous n'avons pas pu réserver {name} trois fois de suite, nous l'avons donc mis en pause. Vérifiez les adresses et relancez-le depuis Livraisons récurrentes."],
        'dropoff.bring_parcel' => ['title' => 'Déposez votre colis au commerce', 'body' => 'La commande {order} est réservée. Déposez le colis chez {store}, {address} ({hours}) et donnez le code {code}. Un livreur le récupère sur place.'],
        'dropoff.stored' => ['title' => 'Votre colis est en entreposage', 'body' => 'Le commerce garde votre colis {code} jusqu\'au {until}, puis il part en livraison. Plus tôt ? Ouvrez la commande et touchez « Livrer maintenant ».'],
        'dropoff.received_customer' => ['title' => 'Le commerce a votre colis', 'body' => 'Votre colis pour la commande {order} est au commerce. Un livreur vient le chercher.'],
        'payment.etransfer_instructions' => ['title' => 'Envoyez votre virement Interac', 'body' => 'Envoyez {amount} par virement Interac à {email} avec {reference} dans le message. Nous gardons votre réservation {hours} heures.'],
        'payment.etransfer_rejected' => ['title' => 'Virement Interac non rapproché', 'body' => "Votre virement de {amount} n'a pas pu être rapproché : {reason}. Contactez-nous si vous l'avez déjà envoyé."],
        'payment.etransfer_to_wallet' => ['title' => 'Virement ajouté à votre portefeuille', 'body' => 'Votre virement de {amount} est arrivé après la fermeture de la réservation ; il est donc dans votre portefeuille. Utilisez-le pour votre prochaine livraison ou retirez-le.'],
        'payment.etransfer_expired' => ['title' => 'Réservation fermée : aucun virement reçu', 'body' => "Nous n'avons pas reçu votre virement de {amount} (référence {reference}) à temps ; la réservation a donc été fermée. Si vous l'avez envoyé, contactez-nous et nous l'ajouterons à votre portefeuille."],
        'offer.received' => ['title' => 'Nouvelle offre', 'body' => '{provider} propose {amount} pour votre demande.'],
        'offer.counter_to_customer' => ['title' => 'Contre-offre du prestataire', 'body' => '{provider} propose {amount}. Acceptez ou répondez.'],
        'review.request' => ['title' => 'Comment était-ce ?', 'body' => "Merci d'avoir choisi {provider}. Pourriez-vous laisser un avis Google rapide ? {link}"],
        'referral.rewarded' => ['title' => 'Crédit de parrainage gagné', 'body' => '{friend} a terminé sa première livraison : {amount} est maintenant dans votre portefeuille.'],
        'loyalty.earned' => ['title' => 'Points gagnés', 'body' => 'Vous avez gagné {points} points de fidélité. Vous en avez maintenant {balance}.'],
        'subscription.started' => ['title' => 'Votre forfait {plan} a commencé', 'body' => 'Nous avons prélevé {amount} de votre portefeuille. Vous avez {included} livraisons ce mois-ci.'],
        'subscription.renewed' => ['title' => 'Votre forfait {plan} est renouvelé', 'body' => 'Nous avons prélevé {amount} de votre portefeuille pour un mois de plus : {included} livraisons.'],
        'subscription.past_due' => ['title' => "Nous n'avons pas pu renouveler votre forfait {plan}", 'body' => "Votre portefeuille n'avait pas {amount}. Rechargez-le et appuyez sur « Payer maintenant » sur la page de votre forfait. D'ici là, les livraisons sont au prix normal."],
        'subscription.cancelled' => ['title' => 'Votre forfait {plan} est terminé', 'body' => 'Votre forfait entreprise est terminé. Vous pouvez en commencer un nouveau à tout moment.'],
        'subscription.card_declined' => ['title' => 'Votre carte a été refusée', 'body' => 'Nous avons tenté de recharger votre portefeuille avec {card} pour le renouvellement de votre forfait, mais la carte a été refusée. Rechargez votre portefeuille ou mettez votre carte à jour pour garder votre forfait.'],
    ];
}

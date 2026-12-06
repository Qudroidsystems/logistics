<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** FAQ answers per language: the French FAQ shows French entries (English ones if there are none yet). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faq_entries', function (Blueprint $table) {
            $table->string('locale', 5)->default('en')->index();
        });
        $rows = [
            ['Réservation', 'Comment obtenir un prix ?', "Entrez les adresses de collecte et de livraison, la taille de l'objet et le véhicule sur notre page d'accueil. Le prix, calculé sur la distance routière, s'affiche aussitôt et reste garanti 10 minutes."],
            ['Réservation', 'La livraison le jour même est-elle rapide ?', "Les livraisons le jour même sont en général récupérées dans l'heure et livrées en environ 2 heures, selon la distance et la circulation."],
            ['Réservation', 'Puis-je planifier une livraison ou la répéter chaque semaine ?', 'Oui. Choisissez « Planifiée » et une heure, ou créez une livraison récurrente dans votre compte (tous les jours, en semaine ou certains jours).'],
            ['Réservation', 'Faut-il un compte pour réserver ?', 'Non. Entrez votre nom, votre courriel et votre téléphone en réservant ; nous créons votre compte et vous envoyons un lien pour choisir un mot de passe.'],
            ['Réservation', 'Pouvez-vous récupérer un meuble ou un achat fait sur Facebook Marketplace ou Kijiji ?', "Oui. Choisissez « Meubles et électroménagers » ou « Achat Marketplace », un fourgon, et ajoutez les coordonnées du vendeur et vos notes pour le livreur."],
            ['Envoi', "Qu'est-ce que je ne peux pas envoyer ?", "Nous ne transportons rien d'illégal ou de dangereux (armes, explosifs, liquides inflammables, drogues), ni animaux vivants, argent liquide ou objets de très grande valeur. Les commerces partenaires n'acceptent ni épicerie, ni meubles, ni liquides."],
            ['Envoi', 'Comment envoyer un objet fragile ?', 'Cochez « Fragile » en réservant. Le livreur est prévenu et le manipule avec soin ; emballez-le bien pour qu\'il supporte une manipulation normale.'],
            ['Commerces de dépôt', 'Comment fonctionne le dépôt dans un commerce partenaire ?', "Réservez et payez en ligne, choisissez « Je le dépose dans un commerce », puis apportez le colis au commerce choisi. Le commerce l'enregistre et un livreur vient le chercher."],
            ['Paiement', 'Comment payer ?', "Par carte en ligne, ou par virement Interac là où c'est offert. Les livreurs n'acceptent pas d'argent liquide : chaque livraison est payée avant la collecte."],
            ['Paiement', 'Puis-je être remboursé ?', "Si nous annulons, ou si une livraison échoue par notre faute, vous êtes remboursé sur votre carte ou votre portefeuille. Faites la demande avec le bouton « Obtenir de l'aide » de la commande."],
            ['Suivi', 'Comment suivre ma commande ?', "Entrez votre code de suivi sur la page Suivre une livraison, ou ouvrez le lien de votre texto ou courriel de confirmation. Vous voyez le livreur sur la carte et l'heure d'arrivée."],
            ['Suivi', 'Comment savoir que le colis a été livré ?', 'Le livreur enregistre une preuve de livraison (photo, nom ou signature du destinataire). Vous recevez un message et la voyez dans votre commande.'],
            ['Entreprises', 'Avez-vous des forfaits pour les entreprises ?', 'Oui : les forfaits mensuels incluent un nombre de livraisons, une répartition prioritaire et une facture mensuelle. Voir Forfaits entreprise.'],
            ['Compte', 'Comment supprimer mon compte ?', "Dans l'application, Compte > Supprimer le compte, ou sur le site à /delete-account."],
        ];
        foreach ($rows as $i => [$cat, $q, $a]) {
            DB::table('faq_entries')->insert(['category' => $cat, 'question' => $q, 'answer' => $a, 'position' => $i * 10, 'published' => true,
                'locale' => 'fr', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('faq_entries')->where('locale', 'fr')->delete();
        Schema::table('faq_entries', function (Blueprint $table) {
            $table->dropColumn('locale');
        });
    }
};

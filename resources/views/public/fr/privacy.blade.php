{{-- Version française de la politique de confidentialité (public/privacy). --}}
<div class="container py-5" style="max-width: 820px">
<div class="pub-card legal">
<h1 class="h3 fw-bold">Politique de confidentialité</h1>
<p class="small text-muted">Dernière mise à jour : 31 octobre 2026</p>
<p>Cette politique explique ce que {{ $brand['name'] }} (« nous ») recueille lorsque vous utilisez notre site Web, l'application client et l'application livreur, pourquoi, avec qui nous le partageons et les choix qui s'offrent à vous. {{ $ca ? 'Nous respectons la Loi sur la protection des renseignements personnels et les documents électroniques (LPRPDE) et la Loi canadienne anti-pourriel (LCAP).' : 'Nous respectons la loi nigériane de 2023 sur la protection des données (Nigeria Data Protection Act).' }}</p>

<h2 class="h5 fw-bold mt-4">Ce que nous recueillons</h2>
<ul>
    <li><strong>Renseignements de compte :</strong> votre nom, votre courriel, votre numéro de téléphone, votre mot de passe (conservé sous forme chiffrée, jamais lisible) et, si vous en ajoutez une, une photo.</li>
    <li><strong>Renseignements de livraison :</strong> adresses de collecte et de livraison, noms et numéros des contacts que vous saisissez, ce que vous envoyez, vos notes, les photos jointes et vos adresses enregistrées.</li>
    <li><strong>Preuve de livraison :</strong> photos, signatures, noms des destinataires et codes enregistrés par le livreur à la remise.</li>
    <li><strong>Paiements :</strong> montants, objet et moyen de paiement. Les numéros de carte sont traités par nos fournisseurs de paiement et n'atteignent jamais nos serveurs. Pour les virements Interac, nous conservons le nom de l'expéditeur et la référence que vous nous donnez.</li>
    <li><strong>Position :</strong> pour les clients, seulement lorsque vous choisissez « Utiliser ma position » sur une carte. Pour les livreurs, tant qu'ils sont en ligne dans l'application, y compris en arrière-plan, afin de proposer des livraisons proches et de montrer aux clients où se trouve leur colis. L'historique détaillé des positions est conservé 60 jours.</li>
    <li><strong>Messages et appels :</strong> la messagerie de l'application entre vous, le livreur et la répartition. Les appels passent par notre numéro relais sans afficher le numéro de l'autre personne ; nous gardons une trace de l'appel, pas de son contenu.</li>
    <li><strong>Livreurs et commerces partenaires :</strong> ce que vous envoyez en postulant (permis, assurance, immatriculation, dossier de conduite, renseignements d'entreprise) et les vérifications que nous faisons.</li>
    <li><strong>Appareil :</strong> version de l'application, type d'appareil et jeton de notification pour vous envoyer des mises à jour.</li>
</ul>

<h2 class="h5 fw-bold mt-4">Pourquoi nous les utilisons</h2>
<ul>
    <li>Pour calculer le prix, réserver, répartir, suivre et effectuer les livraisons, et montrer la preuve de livraison.</li>
    <li>Pour encaisser les paiements, payer les livreurs et les commerces partenaires, émettre reçus et factures, et traiter remboursements et litiges.</li>
    <li>Pour vous envoyer des textos, courriels et notifications sur vos livraisons et votre compte.</li>
    <li>Pour assurer la sécurité du service : prévenir la fraude, vérifier les livreurs et enquêter sur les problèmes.</li>
    <li>Pour vous envoyer des offres, seulement si vous l'avez accepté. Vous pouvez arrêter à tout moment avec le lien de désabonnement ou dans votre compte.</li>
</ul>

<h2 class="h5 fw-bold mt-4">Avec qui nous les partageons</h2>
<ul>
    <li><strong>Les personnes qui effectuent votre livraison :</strong> le livreur et, sur notre plateforme, l'entreprise de livraison choisie reçoivent les adresses, noms, numéros et notes nécessaires.</li>
    <li><strong>Nos fournisseurs</strong>, liés par contrat : hébergement, paiement (par exemple Stripe et Interac), textos et WhatsApp, courriel, cartes et recherche d'adresses, notifications.</li>
    <li><strong>Les autorités</strong>, lorsque la loi l'exige ou pour protéger la sécurité des personnes.</li>
</ul>
<p>Nous ne vendons pas vos renseignements personnels. Certains fournisseurs peuvent conserver des données hors du {{ config('region.country_name') }} ; ils doivent les protéger avec le même niveau d'exigence.</p>

<h2 class="h5 fw-bold mt-4">Durée de conservation</h2>
<p>Nous conservons votre compte tant que vous l'utilisez. L'historique détaillé des positions des livreurs est supprimé après 60 jours. Les documents des candidatures de livreurs refusées sont supprimés après 90 jours. Les dossiers de commandes, de paiements et de factures sont conservés aussi longtemps que l'exigent les lois fiscales et comptables{{ $ca ? ' (en général six ans au Canada)' : '' }}, même après la suppression d'un compte, mais sans votre nom ni vos coordonnées.</p>

<h2 class="h5 fw-bold mt-4">Vos choix et vos droits</h2>
<ul>
    <li>Consultez et corrigez vos renseignements dans votre compte, ou demandez-nous une copie de ce que nous détenons.</li>
    <li>Désactivez les messages promotionnels à tout moment.</li>
    <li>Supprimez votre compte dans l'application (Compte → Supprimer le compte) ou à <a href="{{ route('delete-account') }}">{{ route('delete-account') }}</a>.</li>
    <li>Retirez votre consentement au partage de position dans les réglages de votre téléphone (l'application livreur ne peut pas proposer de livraisons sans lui).</li>
</ul>
@if($contact)<p>Questions ou demandes : <a href="mailto:{{ $contact }}">{{ $contact }}</a>. Nous répondons dans les 30 jours.@if($ca) Si vous n'êtes pas satisfait, vous pouvez vous adresser au Commissariat à la protection de la vie privée du Canada.@endif</p>@endif

<h2 class="h5 fw-bold mt-4">Sécurité</h2>
<p>Nous protégeons vos renseignements par des connexions chiffrées, un accès réservé aux employés qui en ont besoin, la connexion en deux étapes pour le personnel et des journaux d'audit. Aucun système n'est parfaitement sûr ; si une atteinte vous expose à un risque, nous vous en informerons, ainsi que l'autorité compétente, comme l'exige la loi.</p>

<h2 class="h5 fw-bold mt-4">Modifications</h2>
<p>Nous publierons toute modification ici et vous en informerons dans l'application ou par courriel si elle est importante.</p>
<p class="small text-muted mt-4 mb-0">Ce modèle a été préparé pour {{ $brand['name'] }}. Faites-le relire par un avocat avant de vous y fier. En cas de différence, la version anglaise fait foi.</p>
</div>
</div>

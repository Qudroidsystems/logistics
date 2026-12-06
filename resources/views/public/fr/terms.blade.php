{{-- Version française des conditions (public/terms). Même structure ; faites-la relire avec la version anglaise. --}}
<div class="container py-5" style="max-width: 820px">
<div class="pub-card legal">
<h1 class="h3 fw-bold">Conditions d'utilisation</h1>
<p class="small text-muted">Dernière mise à jour : 31 octobre 2026</p>
<p>Ces conditions s'appliquent lorsque vous utilisez le site Web ou l'application client de {{ $brand['name'] }} pour envoyer des colis. En créant un compte ou en réservant une livraison, vous les acceptez, ainsi que notre <a href="{{ route('privacy') }}">politique de confidentialité</a>. Les livreurs ont leurs propres <a href="{{ route('drive.terms') }}">conditions des livreurs</a>.</p>

<h2 class="h5 fw-bold mt-4">Votre compte</h2>
<p>Donnez des renseignements exacts et gardez votre mot de passe confidentiel. Vous êtes responsable des réservations faites depuis votre compte. Vous devez avoir l'âge requis pour conclure un contrat là où vous vivez.</p>

<h2 class="h5 fw-bold mt-4">Prix et paiement</h2>
<ul>
    <li>Le prix affiché est garanti 10 minutes et comprend les taxes indiquées. S'il change avant votre réservation, nous vous montrons d'abord le nouveau prix.</li>
    <li>Vous payez en réservant : par carte, depuis votre portefeuille{{ $ca ? ', par virement Interac' : '' }} ou avec un forfait entreprise. Une réservation par virement Interac est confirmée à la réception du paiement.</li>
    <li>Les forfaits entreprise se renouvellent chaque mois depuis votre portefeuille jusqu'à leur annulation ; un forfait annulé reste actif jusqu'à la fin du mois payé. Les livraisons non utilisées ne sont pas reportées.</li>
</ul>

<h2 class="h5 fw-bold mt-4">Ce que vous pouvez envoyer</h2>
<p>Décrivez votre objet honnêtement et emballez-le pour qu'il supporte une manipulation normale. N'envoyez rien d'illégal ou de dangereux (notamment armes, explosifs, liquides inflammables et drogues), d'animaux vivants, de denrées périssables sans nous prévenir, d'argent liquide ni d'objets de très grande valeur. Les livreurs peuvent refuser un objet qui semble dangereux ou ne correspond pas à la description.</p>

<h2 class="h5 fw-bold mt-4">Collecte et livraison</h2>
<ul>
    <li>Une personne doit être présente à la collecte et à la livraison, ou vous devez donner des instructions claires. L'attente au-delà de quelques minutes peut être facturée.</li>
    <li>Si nous ne pouvons pas livrer après une tentative raisonnable, nous pouvons rapporter l'objet à la collecte ou dans un commerce partenaire, et les frais prévus à votre réservation s'appliquent.</li>
    <li>Lorsque vous déposez un colis dans un commerce partenaire, notre responsabilité commence quand le commerce l'enregistre.</li>
</ul>

<h2 class="h5 fw-bold mt-4">Annulations et remboursements</h2>
<p>Vous pouvez annuler avant la collecte par un livreur. Les frais d'annulation indiqués sur la commande s'appliquent dès qu'un livreur est en route. Les remboursements sont versés dans votre portefeuille ou sur le moyen de paiement d'origine.</p>

<h2 class="h5 fw-bold mt-4">Perte et dommages</h2>
<p>Si un objet est perdu ou endommagé pendant qu'il est sous notre garde, prévenez-nous dans les 7 jours avec « Obtenir de l'aide » sur la commande. Sauf si vous avez acheté une protection supplémentaire, notre responsabilité est limitée à la valeur de l'objet ou, si elle est inférieure, à {{ \App\Support\Money::format((int) config('booking.liability_limit'), true) }} par livraison, et nous ne sommes pas responsables des pertes indirectes. Rien dans ces conditions ne limite les droits que la loi vous accorde en tant que consommateur.</p>

<h2 class="h5 fw-bold mt-4">Fermeture du compte</h2>
<p>Vous pouvez supprimer votre compte à tout moment (voir la <a href="{{ route('delete-account') }}">page de suppression du compte</a>). Nous pouvons suspendre un compte utilisé pour la fraude, le harcèlement de livreurs ou d'employés, ou l'envoi d'objets interdits.</p>

<h2 class="h5 fw-bold mt-4">Différends et droit applicable</h2>
<p>Contactez-nous d'abord et nous tenterons de régler la situation. Ces conditions sont régies par {{ $ca ? 'les lois de l\'Ontario et les lois fédérales du Canada qui s\'y appliquent' : 'les lois de la République fédérale du Nigeria' }}.</p>
@if($contact)<p>Contact : <a href="mailto:{{ $contact }}">{{ $contact }}</a></p>@endif
<p class="small text-muted mt-4 mb-0">Ce modèle a été préparé pour {{ $brand['name'] }}. Faites-le relire par un avocat avant de vous y fier, surtout le montant de responsabilité. En cas de différence, la version anglaise fait foi.</p>
</div>
</div>

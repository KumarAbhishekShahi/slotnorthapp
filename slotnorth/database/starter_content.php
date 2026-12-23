<?php

declare(strict_types=1);

// First version of each public page, added to a new database. Edit pages at /ops/content, not here.
// The legal pages describe what the app does. A lawyer must replace them before the pilot.

return [
    'privacy' => [
        'en-CA' => ['Privacy', '*Draft for review by a lawyer. It must be replaced before the first real patient.*

## Who is responsible
Your clinic is responsible for your information. SlotNorth stores and handles it only to provide the booking service to your clinic.

## What is stored
- Name, date of birth, email and phone
- Appointments and waitlist requests
- Answers to intake forms, which are encrypted
- Your message choices, with the time and wording of each

We never ask for a health card number.

## What we do not do
We do not sell information, use it for advertising, use it to train AI, or share it between clinics.

## Where it is stored
The database, files and backups stay in Canada. Emails and texts may pass through servers outside Canada, so they contain no health details.

## Your choices
Ask your clinic to see or correct your information. Every email has a link to change your message choices. Reply STOP to end texts.'],
        'fr-CA' => ['Confidentialité', '*Ébauche à faire réviser par un avocat. Elle doit être remplacée avant le premier vrai patient.*

## Qui est responsable
Votre clinique est responsable de vos renseignements. SlotNorth les conserve et les traite uniquement pour offrir le service de rendez-vous à votre clinique.

## Ce qui est conservé
- Nom, date de naissance, courriel et téléphone
- Rendez-vous et demandes de liste d\'attente
- Réponses aux formulaires, qui sont chiffrées
- Vos choix de messages, avec l\'heure et le texte de chacun

Nous ne demandons jamais de numéro de carte Santé.

## Ce que nous ne faisons pas
Nous ne vendons pas les renseignements et ne les utilisons ni pour la publicité ni pour entraîner une IA. Ils ne sont pas partagés entre cliniques.

## Où ils sont conservés
La base de données, les fichiers et les copies de sauvegarde restent au Canada. Les courriels et textos peuvent transiter par des serveurs hors du Canada; ils ne contiennent donc aucun détail de santé.

## Vos choix
Demandez à votre clinique de voir ou de corriger vos renseignements. Chaque courriel contient un lien pour modifier vos choix. Répondez ARRET pour cesser les textos.'],
    ],
    'terms' => [
        'en-CA' => ['Terms of use', '*Draft for review by a lawyer. It must be replaced before the first real patient.*

## The service
SlotNorth provides online booking, reminders, a waitlist and intake forms to clinics in Ontario. It does not give medical advice.

## Price and cancelling
Plans renew monthly in Canadian dollars, plus tax. Cancel online at any time. You keep access until the end of the month you paid for. A first charge is refunded if you ask within 14 days.

## Your data
You can export all your data at any time, including after you cancel.'],
        'fr-CA' => ['Conditions d\'utilisation', '*Ébauche à faire réviser par un avocat. Elle doit être remplacée avant le premier vrai patient.*

## Le service
SlotNorth offre aux cliniques de l\'Ontario la prise de rendez-vous en ligne, des rappels, une liste d\'attente et des formulaires d\'accueil. Il ne donne aucun avis médical.

## Prix et annulation
Les forfaits se renouvellent chaque mois en dollars canadiens, taxes en sus. Annulez en ligne en tout temps. L\'accès demeure jusqu\'à la fin du mois payé. Un premier paiement est remboursé si vous le demandez dans les 14 jours.

## Vos données
Vous pouvez exporter toutes vos données en tout temps, même après l\'annulation.'],
    ],
    'security' => [
        'en-CA' => ['Security', '## How information is protected
- Connections use HTTPS.
- Dates of birth, staff notes and form answers are encrypted in the database.
- Staff sign in with a password and a code from their phone.
- Each person sees only what their role needs.
- Every view of a patient record is logged.
- Pages for patients and staff have no advertising or outside trackers.

## If something goes wrong
We aim to tell the clinic within 24 hours of confirming a privacy breach.'],
        'fr-CA' => ['Sécurité', '## Protection des renseignements
- Les connexions utilisent HTTPS.
- Les dates de naissance, les notes du personnel et les réponses aux formulaires sont chiffrées dans la base de données.
- Le personnel se connecte avec un mot de passe et un code reçu sur son téléphone.
- Chaque personne voit seulement ce que son rôle exige.
- Chaque consultation d\'un dossier est consignée.
- Les pages des patients et du personnel n\'ont ni publicité ni traceur externe.

## En cas d\'incident
Nous visons à aviser la clinique dans les 24 heures suivant la confirmation d\'une atteinte à la vie privée.'],
    ],
    'accessibility' => [
        'en-CA' => ['Accessibility', 'We want everyone to be able to book and complete forms. Our target is WCAG 2.2, level AA.

- Every page works with a keyboard.
- Text can be enlarged to 200%.
- Booking, cancelling and forms work without JavaScript.

If something does not work for you, call the clinic to book, and tell us through the contact page so that we can fix it.'],
        'fr-CA' => ['Accessibilité', 'Nous voulons que chacun puisse prendre rendez-vous et remplir ses formulaires. Notre cible est WCAG 2.2, niveau AA.

- Chaque page fonctionne au clavier.
- Le texte peut être agrandi à 200 %.
- La prise de rendez-vous, l\'annulation et les formulaires fonctionnent sans JavaScript.

Si quelque chose ne fonctionne pas pour vous, appelez la clinique et dites-le-nous par la page Nous joindre afin que nous puissions le corriger.'],
    ],
    'agreement' => [
        'en-CA' => ['Clinic agreement', '*Draft for review by a lawyer. It must be replaced before the first real patient.*

## Roles
The clinic is the health information custodian. SlotNorth is its service provider and uses patient information only to provide the service.

## SlotNorth agrees to
- keep patient data in Canada
- not use it for analytics, marketing or AI training
- not share it between clinics
- tell the clinic within 24 hours of confirming a breach
- let the clinic export all its data at any time

## The clinic agrees to
- give each staff member their own sign-in
- not record clinical notes, health card numbers or payment cards
- answer patient requests about their information
- keep records for the time its college requires'],
        'fr-CA' => ['Entente avec la clinique', '*Ébauche à faire réviser par un avocat. Elle doit être remplacée avant le premier vrai patient.*

## Rôles
La clinique est la dépositaire des renseignements sur la santé. SlotNorth est son fournisseur et utilise les renseignements des patients uniquement pour offrir le service.

## SlotNorth s\'engage à
- conserver les données des patients au Canada
- ne pas les utiliser à des fins d\'analyse, de marketing ou d\'entraînement d\'IA
- ne pas les partager entre cliniques
- aviser la clinique dans les 24 heures suivant la confirmation d\'une atteinte
- permettre l\'exportation de toutes les données en tout temps

## La clinique s\'engage à
- donner à chaque membre du personnel son propre accès
- n\'inscrire ni notes cliniques, ni numéros de carte Santé, ni cartes de paiement
- répondre aux demandes des patients sur leurs renseignements
- conserver les dossiers pendant la durée exigée par son ordre'],
    ],
    'help-start' => [
        'en-CA' => ['Set up your clinic', '1. Open **Setup** and complete the six steps.
2. Add at least one service and one person\'s weekly hours.
3. If you use another calendar, export it as an `.ics` file and import it under **Hours**. The times become closed periods. Event titles are not stored.
4. Make a test booking, then publish.

Run both calendars side by side for two weeks before you rely on online booking.'],
        'fr-CA' => ['Configurer votre clinique', '1. Ouvrez **Configuration** et suivez les six étapes.
2. Ajoutez au moins un service et l\'horaire d\'une personne.
3. Si vous utilisez un autre calendrier, exportez-le en fichier `.ics` et importez-le sous **Horaires**. Les plages deviennent des périodes fermées. Les titres ne sont pas conservés.
4. Faites une réservation d\'essai, puis publiez.

Utilisez les deux calendriers en parallèle pendant deux semaines avant de vous fier à la réservation en ligne.'],
    ],
    'help-waitlist' => [
        'en-CA' => ['How the waitlist works', 'When a visit is cancelled at least 2 hours ahead, the time is offered to the person who has waited longest and matches it.

- An offer lasts 30 minutes, or 15 minutes when the visit is under 24 hours away.
- Offers go out from 8 a.m. to 9 p.m.
- The time is held during an offer, so nobody else can book it.
- After five offers without an answer, the time returns to your booking page.

You can stop the offers for a time on the **Waitlist** page.'],
        'fr-CA' => ['Fonctionnement de la liste d\'attente', 'Quand une visite est annulée au moins 2 heures à l\'avance, la plage est offerte à la personne qui attend depuis le plus longtemps et dont les préférences correspondent.

- Une offre dure 30 minutes, ou 15 minutes si la visite a lieu dans moins de 24 heures.
- Les offres partent de 8 h à 21 h.
- La plage est réservée pendant l\'offre.
- Après cinq offres sans réponse, la plage revient sur votre page de réservation.

Vous pouvez arrêter les offres pour une plage à la page **Liste d\'attente**.'],
    ],
];

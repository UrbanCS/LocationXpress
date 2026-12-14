# LocationXpress

Composant Joomla 6 pour une démonstration de gestion de location d’outils. L’administration, le catalogue et les liens individuels partagent les mêmes dossiers sur le serveur.

- [Vérification des exigences](VERIFICATION.md)
- [Connexion Square](SQUARE.md)
- [Scénario de présentation](DEMO.md)
- [Modèle d’inventaire CSV](inventaire-modele.csv)

## Accès

[Espace du personnel](https://locationxpress.ca/gestion/) · [Démonstration sans compte](https://locationxpress.ca/gestion/demo/) · [Administration des accès](https://locationxpress.ca/administrator/index.php?option=com_locationxpress#acces)

Le personnel se connecte à `/gestion/` avec son identifiant et son mot de passe LocationXpress. Les opérations portent sur les mêmes dossiers que dans le composant Joomla. Les comptes du personnel peuvent gérer les dossiers, les paiements des contrats, les tarifs et l’inventaire. Seuls les super utilisateurs Joomla administrent les accès et la connexion Square. La vue de gestion dans Joomla reste accessible avec le droit `core.manage` sur le composant.

Pour inscrire un membre de l’équipe, ouvrir **Composants → LocationXpress → Paramètres → Gérer les accès → Créer un accès** dans Joomla. Pour soi, cocher **C’est mon accès** puis définir un mot de passe sur cet appareil. Pour un collègue, remettre en privé l’identifiant et le code à usage unique affiché une seule fois. Le collègue ouvre **J’ai un code d’activation** sur la page de connexion. Aucune inscription libre, aucun envoi automatique. Les codes expirent après 24 heures.

En cas d’oubli ou de changement d’appareil avant l’activation, choisir **Nouveau code** sur la fiche de l’accès. Le mot de passe existant fonctionne jusqu’au remplacement. **Désactiver** invalide le mot de passe, le code et les sessions dès la prochaine requête. Le menu du profil permet au personnel de changer son mot de passe ou de se déconnecter. Les sessions expirent après 30 minutes d’inactivité et au plus tard après 12 heures.

Le menu public **DEMONSTRATION** ouvre `/gestion/demo/` sans identification. Chaque session dispose d’un jeu fictif distinct, de son [catalogue de test](https://locationxpress.ca/gestion/demo/?catalogue) et de ses propres vues client dans le même navigateur. Les paiements et les envois y restent simulés, même si le comptoir est connecté à des services réels. Les imports y sont limités aux CSV de test de 100 Ko et à 250 produits. La démo repart à zéro après deux heures d’inactivité, via **Mon espace → Réinitialiser la démo** ou à la sortie par **Quitter**.

Le catalogue utilise `/index.php?option=com_locationxpress`. Le lien de menu **Inventaire** peut pointer vers cette URL. Les visiteurs choisissent un ou plusieurs produits et font une demande. Le formulaire crée une nouvelle fiche à vérifier. Il ne fusionne pas automatiquement deux dossiers sur la seule base du courriel.

Un lien individuel permet de consulter un document, de choisir un retour ou de tester une prolongation. Toute personne possédant ce lien accède à ce document. Il expire 30 jours après l’échéance. **Renouveler le lien** invalide la version précédente. Une annulation retire l’accès.

## Installation et données

1. Prévoir PHP 8.3 ou supérieur, mbstring, SimpleXML et ZipArchive. L’accès à cURL est nécessaire aux services de test externes.
2. Exécuter `php dev/tests.php`, `php dev/square-tests.php`, `node dev/portal-tests.mjs`, `node --check component/media/app.js` et `php dev/package.php` à la racine du dépôt.
3. Installer `dist/com_locationxpress.zip` dans **Système → Installation → Extensions**. Pour un transfert DirectAdmin, extraire l’archive `dist/lx-install-121.zip` au-dessus de la racine du site. Choisir **Installer depuis un dossier** et fournir le chemin absolu du dossier extrait.
4. Extraire `dist/lx-gestion-120.zip` à la racine HTTPS du site (`public_html` sur LocationXpress) pour créer `gestion/index.php` et `gestion/demo/index.php`. Ces deux points d’entrée restent identiques en 1.2.1. Ne pas écraser un dossier existant. Le domaine canonique du portail est `locationxpress.ca`. Adapter le domaine dans `portal.php` pour une autre installation.
5. Vérifier que le dossier parent de la racine Joomla est privé et accessible en écriture par PHP. Le composant y crée `lx-data`. Les données fictives sont créées au premier accès et conservées pendant les mises à jour. Ne jamais publier ce dossier. Pour plusieurs installations, isoler chacune dans son propre répertoire parent.
6. Planifier toutes les cinq minutes `php /chemin/vers/joomla/administrator/components/com_locationxpress/cron.php`. Le script fonctionne en ligne de commande uniquement. La ligne datée « LocationXpress OK » confirme le passage. Le tableau de bord rattrape aussi les échéances à l’ouverture.
7. Avant une mise à jour, conserver une copie privée de `lx-data` et l’archive installée. Une désinstallation Joomla laisse les dossiers de gestion et la planification sur le serveur. En cas de retrait, retirer les deux points d’entrée de `gestion/`, rétablir les liens de menu et désactiver la tâche correspondante. Protéger `lx-data/access.json` et ses sauvegardes comme des identifiants. Exclure `sessions-staff/` et `sessions-demo/` des sauvegardes.

## Importer le parc

Utiliser le modèle CSV UTF-8 ou la première feuille d’un classeur XLSX. Limites de 5 Mo et 2 000 lignes. Les séparateurs CSV acceptés sont le point-virgule, la virgule et la tabulation. Les champs **Code**, **Nom**, **Catégorie**, **Quantité** et **Jour** sont requis. Le code identifie le produit. Deux codes identiques dans un fichier annulent tout l’import. Un code existant met à jour sa fiche. Le stock de vente est indépendant du parc locatif. Un nouveau produit utilise le pictogramme générique jusqu’au choix d’une illustration sur sa fiche.

Les tarifs manquants sont calculés à partir du jour à raison de 75 % pour 4 h, 4 journées pour la semaine et 12 journées pour 28 jours. Les jours résiduels sont plafonnés au tarif hebdomadaire et les semaines résiduelles au tarif de 28 jours. Les prolongations sont facturées à leur tarif propre. Les tarifs, la taxe et le pourcentage de retard sont figés à la création du dossier.

## Paramètres de démonstration

La devise est le dollar canadien et les heures sont celles de Toronto. Les exemples utilisent 13 % de taxe et 5 % du tarif journalier par heure de retard commencée. Ces valeurs illustratives sont ajustables dans **Paramètres**. Une première alerte est traitée à cinq heures du retour, puis une relance à une heure si le client n’a pas répondu. Une facture périodique est produite à chaque cycle de 28 jours écoulé jusqu’à la date de retour prévue. Le retour facture le montant restant et les retards. Si toute une période a déjà été facturée, elle ne l’est pas une deuxième fois.

Le catalogue n’offre ni achat direct ni réservation. Une vente peut être préparée au comptoir et réglée par un lien individuel de démonstration. Les messages simulés sont visibles dans **Communications**. Les paiements simulés modifient les données de la démo.

## Paiements et avis clients

Utiliser le [guide Square](SQUARE.md) pour configurer l’application et autoriser le commerçant. La version 1.1 remplace les anciens réglages statiques de paiement Sandbox par la connexion OAuth. Ne pas migrer une installation avec des paiements de l’ancien Sandbox en attente.

Les avis restent simulés sans configuration d’envoi. Les valeurs suivantes peuvent être fournies dans un tableau PHP retourné par `lx-data/settings.php`, sur le serveur privé uniquement.

| Clé | Usage |
| --- | --- |
| `site` | Racine HTTPS de Joomla pour les liens de test, y compris les tâches planifiées |
| `test_email` | Destination unique pour les essais par courriel via PHP mail |
| `test_sms` | Destination unique pour les essais par SMS |
| `sid`, `auth`, `from` | Compte, secret et expéditeur Twilio |
| `delivery_site` | Racine HTTPS de confiance à inclure dans les liens des avis réels |
| `customer_email`, `customer_sms` | Booléens, désactivés par défaut. Autorisent séparément les messages transactionnels réels |

Chaque destination de test a priorité sur le canal réel. Les envois de test quittent le serveur et peuvent être facturés. Ne les activer que pour des coordonnées autorisées. Pour l’envoi direct, une adresse HTTPS de confiance, un dossier de production et l’accord du client consigné sur sa fiche sont nécessaires. Vérifier les coordonnées avant de cocher la case et vérifier le statut dans **Communications**. Une fiche issue du catalogue n’accorde jamais automatiquement cette permission.

Les échecs et les transmissions incertaines sont inscrits dans le journal. Vérifier le fournisseur avant toute nouvelle tentative manuelle. Les confirmations de traitement par un service ne garantissent pas la réception par le destinataire. Les anciens messages simulés ne sont pas renvoyés.

## Tests locaux

Lancer `php -S 127.0.0.1:8912 dev/router.php` avec PHP 8.3 ou supérieur. Le routeur de développement simule l’administration uniquement sur la boucle locale et écrit dans `.local`. Ne jamais le déployer. Ouvrir [la gestion locale](http://127.0.0.1:8912/administrator/index.php?option=com_locationxpress) et [le catalogue local](http://127.0.0.1:8912/index.php?option=com_locationxpress).

Le stockage par fichier JSON verrouillé et remplacement atomique convient à la démonstration. Avant une exploitation réelle, valider les tarifs, les taxes, les pièces comptables et la politique de conservation. Prévoir un stockage transactionnel adapté au volume, un rapprochement comptable, le suivi des remboursements, la traçabilité des consentements et des sauvegardes vérifiées. Aucun numéro de carte n’est requis dans les formulaires.

Les ressources Inter et Lucide sont accompagnées de leurs licences dans `component/media`. Le visuel des équipements est une illustration générée pour la démonstration.

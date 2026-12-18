# LocationXpress

Composant Joomla 6 pour une démonstration de gestion de location d’outils. Chaque espace relie ses dossiers, son inventaire, son catalogue, ses avis et ses paiements.

- [Vérification des exigences](VERIFICATION.md)
- [Catalogue et accessoires](EXPLOITATION.md#catalogue-de-location)
- [Modifier les noms et descriptions en français et en anglais](EXPLOITATION.md#modifier-les-traductions)
- [Gérer les photos des équipements](EXPLOITATION.md#photos-des-équipements)
- [Livraisons, cueillettes et photos](EXPLOITATION.md#livraisons-cueillettes-et-photos)
- [Inscription, validation des factures et groupes CRM](EXPLOITATION.md#comptes-clients-et-groupes)
- [Exploitation, droits du personnel, sauvegardes et reprise](EXPLOITATION.md)
- [Connexion Square](SQUARE.md)
- [Scénario de présentation](DEMO.md)
- [Coordonnées, recherche Google Maps et suggestions facultatives](EXPLOITATION.md#adresse-du-client)
- [Modèle d’inventaire CSV](inventaire-modele.csv)
- [Inventaire complet et réservations hors catalogue](EXPLOITATION.md#inventaire-complet)
- [Archiver ou restaurer un équipement](EXPLOITATION.md#archiver-ou-restaurer-un-équipement)

## Accès

[Espace du personnel](https://locationxpress.ca/gestion/) · [Démonstration sur invitation](https://locationxpress.ca/gestion/demo/) · [Administration des accès](https://locationxpress.ca/administrator/index.php?option=com_locationxpress#acces)

Le personnel se connecte à `/gestion/` avec son identifiant et son mot de passe LocationXpress. Par défaut, il gère les dossiers du site principal, les paiements des contrats, les tarifs et l’inventaire. Les super utilisateurs Joomla administrent les accès et la connexion Square du site principal. La vue de gestion dans Joomla reste accessible avec le droit `core.manage` sur le composant.

Pour une entreprise cliente, créer son invitation puis utiliser **Isoler et autoriser Square** dans **Gérer les accès** avant de communiquer son code. Cette action conserve le code et crée un espace distinct avec des exemples fictifs et un catalogue dédié. Aucune donnée du site principal n’est copiée. Le compte perd l’accès au comptoir partagé et toute session en cours doit se reconnecter. Pour ajouter des collègues à cet espace, utiliser **Inviter un employé** et sélectionner l’entreprise ou passer par **Gérer mon équipe** depuis le compte de son responsable.

Le responsable ainsi désigné utilise **Paramètres → Paiements** depuis son compte. **Retirer l’accès Square** retire le droit de configuration et ferme les sessions, sans fusionner les espaces ni supprimer les paramètres. La suspension des paiements ou la déconnexion du commerçant reste une action distincte. Une désactivation du compte retire aussi le droit de configuration.

Pour inscrire un responsable, ouvrir **Composants → LocationXpress → Paramètres → Gérer les accès → Créer un accès** dans Joomla. Pour soi, cocher **C’est mon accès** puis définir un mot de passe sur cet appareil. Pour un collègue, remettre en privé l’identifiant et le code à usage unique affiché une seule fois. Le collègue ouvre **J’ai un code d’activation** sur la page de connexion. Aucune inscription libre, aucun envoi automatique. Les codes expirent après 24 heures.

En cas d’oubli ou de changement d’appareil avant l’activation, choisir **Nouveau code** sur la fiche de l’accès. Le mot de passe existant fonctionne jusqu’au remplacement. **Désactiver** invalide le mot de passe, le code et les sessions dès la prochaine requête. Le menu du profil permet au personnel de changer son mot de passe ou de se déconnecter. Les sessions expirent après 30 minutes d’inactivité et au plus tard après 12 heures.

Le menu **DEMONSTRATION** ouvre `/gestion/demo/`. Le visiteur entre un [code temporaire géré par Joomla](EXPLOITATION.md#code-de-la-démo), sans créer de compte. Chaque session dispose d’un jeu fictif distinct, de son [catalogue de test](https://locationxpress.ca/gestion/demo/?catalogue) et de ses propres vues client dans le même navigateur. Les paiements et les envois y restent simulés, même si le comptoir est connecté à des services réels. Les imports y sont limités aux CSV de test de 100 Ko et à 250 produits. La démo repart à zéro après deux heures d’inactivité, via **Mon espace → Réinitialiser la démo** ou à la sortie par **Quitter**.

Le catalogue utilise `/index.php?option=com_locationxpress`. Le lien de menu **Inventaire** peut pointer vers cette URL. Les visiteurs choisissent un ou plusieurs produits et font une demande. Le formulaire crée une nouvelle fiche à vérifier. Il ne fusionne pas automatiquement deux dossiers sur la seule base du courriel.

Un lien individuel permet de consulter un document, de choisir un retour ou de tester une prolongation. Toute personne possédant ce lien accède à ce document. Il expire 30 jours après l’échéance. **Renouveler le lien** invalide la version précédente. Une annulation retire l’accès.

## Installation et données

1. Prévoir PHP 8.3 ou supérieur, mbstring, SimpleXML, ZipArchive, GD, PDO MySQL, OpenSSL et zlib. L’accès à cURL est nécessaire aux services de test externes.
2. Exécuter `php dev/tests.php`, `php -d disable_functions=mail dev/activation-tests.php`, `php dev/square-tests.php`, `php dev/square-tests.php --company`, `node dev/portal-tests.mjs`, `php dev/channel-tests.php`, `php dev/storage-tests.php` (PDO SQLite), `php dev/finance-tests.php`, `php dev/mailing-tests.php`, `php dev/language-tests.php`, `php dev/archive-tests.php`, `php dev/catalog-rate-tests.php`, `php dev/catalog-translation-tests.php`, `php dev/photo-tests.php` (GD, ZIP et PDO SQLite), `node --check component/media/photos.js`, `node dev/catalog-language-tests.cjs`, `node dev/interface-tests.cjs`, `node dev/address-tests.cjs`, `node dev/invoice-tests.cjs`, `node --check component/media/catalog.js`, `node --check component/media/routes.js`, `node --check component/media/accounts.js`, `node --check component/media/operations.js`, `node --check component/media/app.js` et `php dev/package.php` à la racine du dépôt.
3. Installer `dist/com_locationxpress.zip` dans **Système → Installation → Extensions**. Pour un transfert DirectAdmin, extraire l’archive `dist/lx-install-220.zip` au-dessus de la racine du site. Choisir **Installer depuis un dossier** et fournir le chemin absolu du dossier extrait.
4. Extraire `dist/lx-gestion-120.zip` à la racine HTTPS du site (`public_html` sur LocationXpress) pour créer `gestion/index.php` et `gestion/demo/index.php`. Ces deux points d’entrée sont inchangés depuis 1.2.0. Ne pas écraser un dossier existant. Le domaine canonique du portail est `locationxpress.ca`. Adapter le domaine dans `portal.php` pour une autre installation.
5. Vérifier que le dossier parent de la racine Joomla est privé et accessible en écriture par PHP. Le composant y crée `lx-data`. Les données fictives sont créées au premier accès et conservées pendant les mises à jour. Ne jamais publier ce dossier. Pour plusieurs installations, isoler chacune dans son propre répertoire parent.
6. Planifier toutes les cinq minutes `php /chemin/vers/joomla/administrator/components/com_locationxpress/cron.php`. Le script fonctionne en ligne de commande uniquement. La ligne datée « LocationXpress OK » confirme le passage. Le nombre entre parenthèses indique combien d’espaces ont été traités, site principal compris. Le tableau de bord rattrape aussi les échéances à l’ouverture.
7. Sur une installation neuve, suivre la [migration MySQL et le contrôle des sauvegardes](EXPLOITATION.md). Avant une mise à jour, conserver une copie privée de la base, de `lx-data` et de l’archive installée. Une désinstallation Joomla laisse les dossiers de gestion et la planification sur le serveur. En cas de retrait, retirer les deux points d’entrée de `gestion/`, rétablir les liens de menu et désactiver la tâche correspondante. Protéger `lx-data/access.json` et ses sauvegardes comme des identifiants. Exclure `sessions-staff/` et `sessions-demo/` des sauvegardes.

## Importer le parc

Utiliser le modèle CSV UTF-8 ou la première feuille d’un classeur XLSX. Limites de 5 Mo et 2 000 lignes. Les séparateurs CSV acceptés sont le point-virgule, la virgule et la tabulation. Les champs **Code**, **Nom**, **Catégorie**, **Quantité** et **Jour** sont requis. Le code identifie le produit. Deux codes identiques dans un fichier annulent tout l’import. Un code existant met à jour sa fiche. Le stock de vente est indépendant du parc locatif. Un nouveau produit utilise le pictogramme générique jusqu’au choix d’une illustration sur sa fiche.

Les tarifs manquants sont calculés à partir du jour à raison de 75 % pour 4 h, 4 journées pour la semaine et 12 journées pour 28 jours. Les jours résiduels sont plafonnés au tarif hebdomadaire et les semaines résiduelles au tarif de 28 jours. Les prolongations sont facturées à leur tarif propre. Les tarifs, la taxe et le pourcentage de retard sont figés à la création du dossier.

## Paramètres de démonstration

La devise est le dollar canadien et les heures sont celles de Toronto. Les exemples utilisent 13 % de taxe et 5 % du tarif journalier par heure de retard commencée. Ces valeurs illustratives sont ajustables dans **Paramètres**. Une première alerte est traitée à cinq heures du retour, puis une relance à une heure si le client n’a pas répondu. Une facture périodique est produite à chaque cycle de 28 jours écoulé jusqu’à la date de retour prévue. Le retour facture le montant restant et les retards. Si toute une période a déjà été facturée, elle ne l’est pas une deuxième fois.

Dans le catalogue, **Mon compte → Créer un compte** envoie un lien d’activation par courriel. Le client dispose de 24 h pour choisir son mot de passe. L’équipe valide séparément l’accès aux factures et aux paiements dans **Clients → Comptes à valider**. **Ma demande** permet de choisir du matériel et de demander des renseignements sans réserver de stock. Une vente peut être préparée au comptoir et réglée par un lien individuel de démonstration. Les messages simulés sont visibles dans **Communications**. Les paiements simulés modifient les données de la démo.

## Paiements et avis clients

Utiliser le [guide Square](SQUARE.md) pour configurer l’application et autoriser le commerçant. La version 1.1 remplace les anciens réglages statiques de paiement Sandbox par la connexion OAuth. Ne pas migrer une installation avec des paiements de l’ancien Sandbox en attente.

### Configurer les communications de l’entreprise

Dans Joomla, ouvrir **Gérer les accès → Gérer les avis** à côté de l’entreprise. **Autoriser la gestion des avis** délègue le paramétrage au responsable de son espace isolé. Ce droit nécessite aussi l’accès de gestion Square. Le retrait du droit de gestion des avis conserve les envois déjà configurés. Pour suspendre les transmissions, désactiver chaque canal.

Le responsable se connecte à [la gestion des communications](https://locationxpress.ca/gestion/#communications) et ouvre **Communications → Configurer les avis**. La démo sans compte reste isolée. Les identifiants et les réglages sont conservés dans les fichiers privés `channels.bin` et `channels.key` de l’entreprise. Protéger et sauvegarder ces deux fichiers comme les fichiers Square.

1. Cliquer sur **Tester le courriel**. L’expéditeur est le compte système du domaine LocationXpress. Pour une installation sur un autre domaine, adapter les constantes `DELIVERY_SENDER` et `DELIVERY_ORIGIN` de `channels.php` avant de préparer l’archive.
2. Pour les SMS, choisir **Configurer Twilio**. Utiliser le SID de compte, le jeton d’authentification et le numéro Twilio de cette entreprise au format international. Ne jamais communiquer le jeton par courriel ni le conserver dans Git. Cliquer sur **Tester le SMS**. Des frais Twilio peuvent s’appliquer.
3. Envoyer un test à une coordonnée autorisée, puis cliquer sur **Confirmer la réception** après avoir vérifié la référence du message reçu. La confirmation est possible pendant 24 h. Un test ne contient aucun lien de dossier. L’adresse et le numéro de test ne sont pas réutilisés pour les avis.
4. Pour chaque canal validé, choisir **Activer les envois**, cocher les avis transactionnels et, si souhaité, **Inclure les rappels de retour**. Vérifier le dernier passage de la tâche planifiée et le statut des communications.
5. Sur la fiche du client, vérifier les coordonnées, choisir les canaux et consigner son accord. En mode simulation Square, cocher **Dossier réel au comptoir** à la création pour envoyer les avis d’une location réelle sans permettre un paiement en ligne. Sans cette case, la simulation ne contacte pas le client. Les dossiers Square de production utilisent les canaux actifs. Les dossiers Sandbox et les exemples restent en simulation.

Les rappels concernent les locations actives sans réponse et encore en cours. Une location de quatre heures reçoit uniquement le rappel à une heure du retour. Une réponse, un retour ou l’échéance arrête les rappels. La tâche vérifie les dossiers toutes les cinq minutes sur le site déployé.

### Vendre par lien individuel

Une fois Square actif en production, ouvrir **Commandes et devis → Vente**, vérifier le stock de vente et créer un dossier réel. La confirmation peut déjà inclure le lien privé si le client a accepté les avis. **Copier le lien de paiement** permet de le partager individuellement. Le client ouvre ce lien puis choisit **Payer le solde**. Le dossier n’est soldé qu’après vérification du montant et du paiement auprès de Square. Un lien de test reste un lien de test après la mise en production.

### Compatibilité avec les réglages manuels

Les avis restent simulés sans configuration d’envoi. Les valeurs suivantes peuvent être fournies dans un tableau PHP retourné par `lx-data/settings.php` pour le site principal ou `lx-data/companies/<identifiant>/settings.php` pour une entreprise, sur le serveur privé uniquement. Les entreprises n’héritent pas des réglages d’envoi du site principal.

| Clé | Usage |
| --- | --- |
| `site` | Racine HTTPS de Joomla pour les liens de test, y compris les tâches planifiées |
| `test_email` | Destination unique pour les essais par courriel via PHP mail |
| `test_sms` | Destination unique pour les essais par SMS |
| `sid`, `auth`, `from` | Compte, secret et expéditeur Twilio |
| `delivery_site` | Racine HTTPS de confiance à inclure dans les liens des avis réels |
| `customer_email`, `customer_sms` | Booléens, désactivés par défaut. Autorisent séparément les messages transactionnels réels |

Les anciennes destinations de test du fichier PHP redirigent les avis et leurs liens privés. Ne pas les employer pour tester une entreprise active. Retirer les réglages manuels du canal avant d’utiliser le formulaire. Chaque destination de test a priorité sur le canal réel. Les envois de test quittent le serveur et peuvent être facturés. Ne les activer que pour des coordonnées autorisées. Pour l’envoi direct, une adresse HTTPS de confiance, un dossier réel au comptoir ou en production Square et l’accord du client consigné sur sa fiche sont nécessaires. Vérifier les coordonnées avant de cocher la case et vérifier le statut dans **Communications**. Une fiche issue du catalogue n’accorde jamais automatiquement cette permission.

Les échecs et les transmissions incertaines sont inscrits dans le journal. Vérifier le fournisseur avant toute nouvelle tentative manuelle. Les confirmations de traitement par un service ne garantissent pas la réception par le destinataire. Les anciens messages simulés ne sont pas renvoyés.

## Tests locaux

Lancer `php -S 127.0.0.1:8912 dev/router.php` avec PHP 8.3 ou supérieur. Le routeur de développement simule l’administration uniquement sur la boucle locale et écrit dans `.local`. Ne jamais le déployer. Ouvrir [la gestion locale](http://127.0.0.1:8912/administrator/index.php?option=com_locationxpress) et [le catalogue local](http://127.0.0.1:8912/index.php?option=com_locationxpress).

Le stockage initial sur fichiers permet les essais locaux. Le site déployé utilise MySQL. Avant une exploitation commerciale, valider les tarifs, les taxes, les pièces comptables, les sauvegardes externes et la politique de conservation avec l’entreprise. Aucun numéro de carte n’est requis dans les formulaires.

Les ressources Inter et Lucide sont accompagnées de leurs licences dans `component/media`. Le visuel des équipements est une illustration générée pour la démonstration.

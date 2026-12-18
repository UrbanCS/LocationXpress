# Vérification de la démo LocationXpress

**18 décembre 2026 · Joomla · Version 2.2.0**

[Gestion](https://locationxpress.ca/gestion/) · [Démo sur invitation](https://locationxpress.ca/gestion/demo/) · [Accès du personnel](https://locationxpress.ca/administrator/index.php?option=com_locationxpress#acces) · [Catalogue public](https://locationxpress.ca/index.php?option=com_locationxpress) · [Paiements](https://locationxpress.ca/administrator/index.php?option=com_locationxpress#paiements)

La démo est installée. Le compte Square du client n’est pas connecté. Les paiements et les SMS restent simulés. Les courriels et rappels sont activés pour les dossiers réels autorisés dans l’espace client. La démo sans compte reste entièrement simulée. Deux courriels de test ont été reçus dans Outlook. Aucun locataire contacté, aucun SMS envoyé et aucun débit effectué.

## Contrôles de la version 2.2.0

- 726 contrôles automatisés réussis et cinq PDF générés. Les essais couvrent les droits d’accès, les fichiers invalides, les modifications concurrentes, l’archivage, le retrait de la dernière photo et la restauration des photos chiffrées.
- Sur une copie locale, ajout d’une seconde photo, rotation, changement de photo principale, enregistrement et réouverture de la galerie. Vérification du choix des vignettes et du zoom au catalogue, puis remplacement, annulation et suppression dans la gestion.
- Publication de 58 fichiers Joomla contrôlés. Sauvegarde chiffrée et vérification SQL avant et après le transfert. Les 194 équipements par espace utilisent 192 images distinctes. Les 388 réponses HTTPS correspondent aux empreintes SHA-256 des fichiers sources. Les autres données de l’inventaire sont identiques avant et après le transfert.
- Sur le site, ouverture de la chargeuse PT-30 dans les deux catalogues et la gestion. Vérification de la photo locale de 1 200 × 806 pixels et de l’agrandissement. Rotation puis annulation dans la gestion sans enregistrer de contenu d’essai.

## Contrôles de la version 2.1.9

- 690 contrôles automatisés réussis et cinq PDF générés. Essais de création et de modification bilingues, de droits d’inventaire, de refus des versions périmées et de conservation des fiches privées.
- Sur une copie locale, saisie des deux noms et descriptions, texte français en gras, hyperlien anglais, changement d’onglet et aperçu. Enregistrement puis relecture dans la gestion et le catalogue. Recherche par les deux noms et vérification de l’affichage sur téléphone.
- Installation Joomla contrôlée sur les 56 fichiers et sauvegardes SQL chiffrées vérifiées avant et après. Les 194 fiches de chaque espace ont passé un essai de modification et de restauration en mémoire. Les empreintes des inventaires n’ont pas changé.
- Dans la gestion en ligne, vérification des deux onglets et de l’aperçu anglais sur une fiche importée, sans y enregistrer de texte de test. Les réponses publiques des deux catalogues contiennent les mêmes 194 fiches bilingues par espace avant et après publication.

## Contrôles de la version 2.1.8

- 663 contrôles automatisés réussis, dont 17 sur les liens d’activation et 154 sur le portail. Cinq PDF générés. Tests de courriels français et anglais en texte brut et HTML, de renvoi, de limitation des envois et d’échec du transport.
- Le navigateur local a suivi le bouton du courriel fictif jusqu’à la création du mot de passe et à l’écran d’attente de validation. Les liens expirés, déjà utilisés, remplacés ou soumis à une autre entreprise ont été refusés. Les anciens codes restent utilisables.
- Les tests HTTP ont confirmé le blocage des factures et des paiements avant validation. Seule la reconnexion après autorisation par le personnel habilité donne accès aux factures de la fiche choisie.
- Installation Joomla vérifiée sur les 56 fichiers. Sauvegardes SQL chiffrées vérifiées avant et après la mise en ligne. Contrôle des menus en français et en anglais dans les deux catalogues.
- Un seul envoi réel sur le catalogue principal. Réception confirmée dans Outlook. Inscription de test sans fiche associée et sans accès aux factures. Le lien réel est resté à la disposition du destinataire.

## Contrôles de la version 2.1.7

- 633 contrôles automatisés réussis, plus cinq PDF générés et relus. Les essais incluent la modification de la langue du document, le maintien du paramètre d’entreprise, l’isolement du relevé privé et le refus d’un import qui modifie le stock.
- Les deux catalogues publics affichent par défaut les mêmes 194 titres français distincts. Les 194 titres changent en anglais dans chaque espace. Contrôle par HTTPS des textes, catégories et sources de chaque produit. Les champs commerciaux, photos, références et accessoires correspondent aux données de chaque espace avant intervention.
- Les 193 paires de pages fournisseur accessibles ont des liens réciproques et des prix et durées cohérents. La description du ventilateur sur pied de 30 po a été traduite à partir du texte sauvegardé car les pages du fournisseur renvoyaient une erreur 404.
- Dans le navigateur, contrôles des fiches détaillées, du filtre, de la recherche bilingue et de la conservation des produits sélectionnés dans la demande. Aucun formulaire soumis. Les changements de langue de Joomla ont été simulés en local. Le test avec GPTranslate reste à faire après installation et raccordement au gabarit public.
- Les 56 fichiers déployés correspondent à l’archive. Sauvegardes SQL chiffrées vérifiées avant et après la publication dans les deux espaces.

## Contrôles de la version 2.1.6

- 613 contrôles automatisés réussis. Les cas bilingues couvrent notamment le choix sur une demande, la validation du compte, la priorité du dossier, la conservation des factures émises, les avis, les rappels et la vérification de la langue des destinataires des groupes. Les tests de transmission utilisent des services simulés.
- Cinq PDF générés et relus, dont une facture longue de sept pages. Le test local en navigateur confirme qu’une réservation avec une exception en anglais produit une facture en anglais au même montant, avec les boutons de téléchargement et d’impression.
- Les 55 fichiers installés ont été comparés à l’archive et les sept scripts modifiés ont été contrôlés par HTTPS. Les sauvegardes SQL chiffrées ont été vérifiées avant et après installation.
- En production, vérification du choix français ou anglais dans **Ma demande**, **Créer un compte**, **Ajouter un client** et **Nouvelle réservation**. Aucun formulaire de test soumis en ligne, aucun envoi réel et aucun changement aux équipements. La traduction automatique du catalogue reste distincte de cette préférence.

## Contrôles de la version 2.1.5

- Les 588 contrôles automatisés ont réussi, dont huit nouveaux tests de tri. Les essais couvrent les accents, les nombres, les homonymes, les lignes sans description, les noms des fiches liées et les filtres sur 1 180 lignes fictives.
- En ligne, le menu et le titre affichent **Livraisons / cueillettes**. Vérification des 194 équipements actifs et des six archives dans les deux sens. Dans **Inventaire complet**, contrôles du passage à la page suivante, du retour à l’ordre du fichier, du maintien de la sélection et du filtre de validation. Aucune réservation créée.
- Contrôle du rendu sur ordinateur et mobile. Les 55 fichiers publiés correspondent à l’archive. Vérification des sauvegardes chiffrées en SQL avant et après installation.

## Contrôles de la version 2.1.4

- Les 580 contrôles automatisés ont réussi, dont 12 nouveaux contrôles du favicon dans `dev/portal-tests.mjs`. La page de connexion, l’activation, la gestion Joomla, le portail du personnel et la démonstration utilisent le calendrier et la coche du logo fourni.
- Les quatre PNG transparents de 16, 32, 48 et 64 pixels ont été contrôlés sur fond clair et foncé. Leurs empreintes SHA-256 sur le site correspondent aux fichiers locaux. Les pages publiques du catalogue restent indépendantes.
- Ouverture du tableau de bord et vérification de la demande du code de démo dans le navigateur. Les 55 fichiers installés correspondent à l’archive Joomla. Les sauvegardes chiffrées ont été vérifiées en SQL avant et après installation.

## Contrôles de la version 2.1.3

- Les 568 contrôles automatisés ont réussi. Les six nouveaux cas de `node dev/interface-tests.cjs` vérifient la correspondance des photos par numéro de produit, le nom conservé au contrat, les dossiers à plusieurs équipements, la photo du catalogue, les fiches archivées et les illustrations de remplacement.
- Sur une copie locale, puis dans une réservation existante en ligne, la photo de la nacelle Sinoboom apparaît dans la liste des réservations, dans **Livraisons et ramassages** et dans le détail du contrat. Aucune modification du dossier nécessaire.
- Les 51 fichiers de l’extension ont été vérifiés avant et après installation. Les sauvegardes chiffrées ont été vérifiées en SQL. Les deux espaces conservent leurs 244 contrats au total et disposent chacun de 194 références avec une adresse de photo renseignée.

## Contrôles de la version 2.1.2

- Les 562 contrôles automatisés ont réussi, dont les 54 scénarios de `php -d disable_functions=mail dev/catalog-rate-tests.php` et les 20 contrôles de `node dev/interface-tests.cjs`. Trois factures PDF générées.
- Essai sur une copie des 194 références. Pour chacune, le prix calculé correspond au tarif publié pour sa période. La réservation en double et la demi-journée sans tarif ont été refusées. Dans le navigateur, essais des tarifs à la journée, à la semaine et au minimum de dix jours, puis simulation locale d’une double réservation.
- Les deux catalogues affichaient une unité disponible pour chacun des 194 équipements après publication. Les 192 préfixes de chaque catalogue ont été retirés. Tous les prix affichés sont inchangés. Deux fiches du catalogue principal avaient déjà leur unité et leur grille complète. Les six fiches archivées, les 243 contrats et les 1 180 lignes privées ont été préservés.
- Les 51 fichiers installés correspondent à l’archive. Les sauvegardes chiffrées ont été vérifiées en SQL avant et après la mise à jour. Aucun dossier créé en production pour les essais.

## Contrôles de la version 2.1.1

- Les 32 contrôles de `php -d disable_functions=mail dev/archive-tests.php` couvrent les permissions, les demandes, les disponibilités, les anciens dossiers, les accessoires, le relevé privé, les réimportations et la restauration. Les 502 contrôles de la suite ont réussi, ainsi que la génération des trois PDF de test.
- Essais locaux dans le navigateur sur ordinateur et dans un cadre de 390 pixels. Archivage, annulation, restauration, contrôle des sélecteurs de location et de réservation. Un équipement interne restauré est resté privé. Le retrait puis la restauration d’une fiche publique ont fait passer le catalogue de 194 à 193 fiches, puis à 194.
- Installation en ligne par Joomla. Les 51 fichiers correspondent à l’archive. Sauvegarde chiffrée et vérification de restauration SQL avant et après installation. Les deux espaces conservent leurs 243 contrats au total, chacun de leurs catalogues affiche 194 fiches et le relevé privé de l’entreprise contient toujours 1 180 lignes. Vérification avec Webaction de la confirmation suivie d’une annulation. Aucun équipement archivé sur le site lors du déploiement.

## Contrôles de la version 2.1.0

- Installation Joomla réussie. Les 51 fichiers correspondent à l’archive vérifiée. Sauvegardes chiffrées et tests de restauration SQL avant et après la mise à jour. Les deux espaces conservent 243 contrats au total, 194 produits publics chacun et les 1 180 lignes privées de J. Connelly.
- Sur le site, contrôles en lecture seule du tri dans **Nouvelle location** et **Nouvelle réservation**, de la boîte de dialogue **Hyperlien**, de l’aperçu, des filtres de tournée, de la création de groupe et du nombre de fiches dans chaque catalogue. Les vérifications des courriels ont été effectuées uniquement en local.

- `node dev/interface-tests.cjs` vérifie le tri français, les homonymes, la recherche, les destinations de liens, la mise en forme, les anciennes descriptions et les paramètres des itinéraires.
- `php -d disable_functions=mail dev/mailing-tests.php` vérifie les droits par entreprise, la simulation, la confirmation, les doublons, le retrait du consentement, le désabonnement, les lots et les échecs avec un service de courriel fictif.
- Vérification dans le navigateur en local sur deux formulaires de réservation et de location. Enregistrement d’une description avec lien et contrôle de son rendu dans le catalogue. Simulation sur deux groupes qui se recoupent et vérification des statuts dans Communications. Aucun courriel réel envoyé pour ces essais.

## Contrôles de la version 2.0.0

- Installation avec Joomla sur le site de démonstration. Les 45 fichiers installés correspondent à l’archive. Sauvegarde chiffrée et contrôle de restauration SQL avant et après publication. Les deux espaces conservent les 243 contrats et le relevé privé de 1 180 lignes.
- Le [site source](https://www.jconnellyrental.com/en/rental/) et son plan du site donnent les mêmes 194 URL. Contrôle des titres, des tarifs, des durées, des descriptions et des liens photo après relecture des deux espaces. Chaque catalogue affiche 176 offres de 24 h, 4 à la semaine et 14 à la journée avec 10 jours minimum. Chaque gestion conserve aussi les 6 exemples à l’interne.
- Vérification sur le site des fiches, du formulaire d’inscription, des outils de description, des filtres de tournée et des commandes CRM. Aucune inscription réelle, invitation ou opération financière créée pendant ces essais.
- Tests locaux avec des identités fictives. Le livreur voit sa tournée du jour, enregistre et relit une photo. Le serveur refuse une autre étape et retire l’accès après réaffectation. Le test de restauration compare la photo privée octet par octet. Un accessoire interne reste exclu des fiches publiques.
- Inscription, validation manuelle, activation unique et révocation vérifiées. Le paiement simulé de 237,30 $ solde la facture concernée dans le navigateur et laisse l’autre solde inchangé. Le serveur refuse un montant différent, une autre fiche ou un second règlement. Les paiements réels et le suivi GPS en direct restent à valider avec les fournisseurs.
- La suite de 420 contrôles décrite ci-dessous et les 13 contrôles d’adresses ont réussi. Les tests PDF ont produit deux documents d’une page et un de sept pages.

## Résultat par exigence

| Exigence | État | Vérification et limite |
| --- | --- | --- |
| Accès du personnel | Déployé | Connexion autonome, invitations à usage unique, modification de mot de passe, expiration et désactivation. Les responsables peuvent gérer les employés et les livreurs de leur espace. |
| Gestion Square par entreprise | Déployée | Droit accordé au compte invité avant activation, avec ses propres dossiers et son catalogue. Connexion effective du commerçant à valider avec ses clés. |
| Démo sur invitation | Déployée | Le menu DEMONSTRATION demande un code temporaire. Chaque session dispose de son propre tableau de bord fictif et de son catalogue de test. |
| Import de l’inventaire | Déployé | Import CSV et XLSX au comptoir, CSV de test en démo et relevé Excel dans Inventaire complet. La première réservation crée une fiche interne après confirmation du stock et des tarifs. |
| Commande client | Fonctionnel en démo | Conversion soumission → commande → réservation testée. |
| Demi-journée, journée, mois de 28 jours | Fonctionnel en démo | Raccourcis 4 h, 1 jour, 7 jours, 28 jours. Deux cycles successifs testés sans double facture. |
| Confirmation au client | Partiel | Canal courriel testé sur une adresse autorisée. Premier test classé en indésirables, deuxième visible dans la boîte de réception après activation de DKIM et publication de DMARC en observation. Twilio reste à connecter. |
| Avertissement avant retour | Partiel | Courriel activé et exécution planifiée vérifiée. Rappels à 5 h et 1 h sans réponse, à 1 h seulement pour une demi-journée. Déclenchement testé avec un transport local simulé. Aucun rappel envoyé à un locataire. |
| Prolongation payée | Partiel | Options 4 h et 1 jour selon le stock. Heure de retour modifiée après paiement confirmé. Tests sans débit réel. |
| Facturation | Fonctionnel en démo | Factures périodiques et de retour, solde après paiements, historique par contrat, impression et export. Taux à faire approuver. |
| Soumission envoyée au client | Partiel | Création et envoi simulé de L-1119 pour 158,20 $ avec la génératrice et le perforateur. Lien privé disponible. |
| Liste des réservations et locations en cours | Fonctionnel en démo | 9 réservations et 16 locations actives lors de la vérification. Les compteurs reflètent les dossiers. |
| Inventaire public et demandes | Fonctionnel en démo | Deux articles sélectionnés sur le site et demande enregistrée. Fiche client et soumission préremplies. Le visiteur ne réserve aucun stock. |
| Paiement Square | Intégré, à connecter | Configuration OAuth, choix d’un établissement actif en CAD, activation explicite, vérification des paiements, renouvellement et déconnexion. Tests avec API simulée uniquement. |
| Vente en ligne | Partiel | Vente par lien individuel de 915,30 $ vérifiée dans le navigateur en simulation. Solde nul et une seule facture après actualisation. Les tests locaux simulent aussi le fournisseur en mode production. Aucune boutique publique, conformément à la phase actuelle. |
| Gestion des clients | Fonctionnel en démo | Création, modification, préférences d’avis, historique et état de compte. |
| Retard au pourcentage horaire | Fonctionnel en démo | Calcul au retour, taux appliqué au tarif journalier par heure commencée. Exemple de deux heures facturées pour une heure et une seconde. |
| Couleurs des clients | Fonctionnel en démo | Vert au compte, jaune sur réception, rouge dépôt requis, noir bloqué, gris autre. Contrôle serveur des comptes bloqués. |
| Présentation et téléphone | Fonctionnel en démo | Navigation sombre et orange, recherche, actions rapides, photos, répartition, départs sur 30 jours et alertes. Pas de défilement horizontal constaté sur les vues testées. |

## Contrôles de la version 1.9.0

- Réservation au comptoir depuis un relevé partagé, réservation de deux équipements à la demi-journée et refus d’un créneau déjà complet dans le navigateur local. Liste et formulaire sans débordement horizontal à 390 pixels.
- Tests SQL de la confirmation initiale, des identifiants répétés, des conflits et de la réutilisation des tarifs. Aucun enregistrement partiel après refus. Les articles restent hors catalogue après modification et les demandes publiques sont refusées pour ces articles.
- Tests du portail avec une délégation explicite à une seule entreprise. La confirmation renvoie uniquement le numéro et le total. Retrait indépendant de la réservation et révocation complète lors du retrait du relevé.
- En ligne, contrôle du formulaire délégué sans enregistrement et vérification des six produits du catalogue de l’entreprise. Sauvegardes et contrôles de restauration SQL réussis avant et après la mise à jour.

## Contrôles de la version 1.8.0

- Les formulaires **Ajouter un client** et **Ma demande** proposent les mêmes coordonnées. Création, relecture et modification testées en local. La création rapide depuis une location reprend le client et son adresse avec appartement. Les anciens champs libres restent lisibles.
- Recherche vérifiée sur une adresse publique dans Google Maps. Le collage répartit les champs et propose une confirmation avant de remplacer une adresse existante. Les deux formulaires tiennent sans débordement horizontal à 390 pixels. La commande `node dev/address-tests.cjs` ajoute 13 contrôles de format et de construction du lien.
- Les suggestions Google Places ont été testées avec des réponses simulées, au clavier dans le navigateur et côté serveur. Les tests vérifient l’isolement des espaces, le chiffrement de la clé, le plafond de requêtes et la restauration. Aucune clé réelle n’a été saisie, aucun test Google Places facturable n’a été effectué.
- Après installation, les trois espaces affichent **Recherche sans clé**. Les deux formulaires en ligne ont été vérifiés sans les envoyer. Les sauvegardes et les contrôles de restauration SQL ont réussi avant et après la mise à jour.

## Contrôles de la version 1.7.1

- En ligne, le menu, le tableau de bord et le catalogue de démonstration exigent un code. Essais réussis de l’ouverture par code puis de la déconnexion et du retour à l’écran verrouillé. Le catalogue principal reste public et le personnel conserve sa page de connexion.
- Les essais locaux couvrent les sessions antérieures à la mise à jour, les requêtes directes, les droits de gestion, les codes incorrects, les limites d’essais, le remplacement, la révocation et l’expiration des accès. Les contrôles de restauration SQL ont réussi avant et après la mise à jour.

## Contrôles de la version 1.7.0

- Essai local d’une demande de deux jours avec adresse de livraison différente de l’adresse du client, puis reprise des renseignements dans la soumission. Les deux formulaires tiennent sur un écran de 390 pixels de large avec le choix « Autre adresse ».
- Ouverture des deux catalogues en ligne, vérification des avis actifs après rechargement et téléchargement d’une facture dans la démo. Le serveur a accepté un seul courriel fictif pour les avis du catalogue. Réception à confirmer.
- La commande `node dev/invoice-tests.cjs` vérifie deux factures d’une page, en livraison et en ramassage, puis une facture de 50 lignes sur sept pages. Les contrôles portent sur la génération, la pagination, les montants et le lieu de remise. Les deux exemples avec logo ont aussi été vérifiés visuellement.

## Contrôles de la version 1.6.3

- Renouvellement d’une invitation initiale encore valide. Le code d’origine permet l’activation après l’ancienne échéance. Le renouvellement est refusé après expiration ou activation, sans autorisation ou avec une version périmée.

## Contrôles de la version 1.6.2

- Partage d’un seul relevé avec un compte actif de l’espace partagé, sans modification de ses dossiers ni accès aux réglages de l’autre entreprise.
- Vérification sur des comptes fictifs de la consultation, des notes, de la révocation immédiate, du refus d’import et de l’interdiction de choisir une autre entreprise depuis le portail.

## Contrôles de la version 1.6.1

- Comparaison des valeurs de chaque cellule avec une lecture Excel indépendante. Empreintes du fichier et des lignes identiques après relecture sur le serveur. Les six fiches du catalogue sont restées inchangées.
- Accès contrôlé par entreprise. Les tests couvrent le refus en démo, sur le catalogue, pour les employés et depuis une autre entreprise. Les validations sont testées sur des données fictives.
- Sauvegarde chiffrée et contrôle de restauration SQL après l’import. Les données sources et les notes de validation sont conservées hors du dépôt.

## Contrôles de la version 1.5

- Deux espaces et 237 dossiers, exemples compris, relus après migration MySQL. Catalogue, accès et réglages de communication conservés. Une copie issue de MySQL a été restaurée dans une génération de test puis la transaction a été annulée. Le 14 décembre à 13 h 35, le serveur a confirmé sa première copie automatique avec contrôle de restauration. Les deux catalogues, la démo et le portail de gestion répondaient après la bascule.
- Gestion des employés par entreprise et autorisations contrôlées côté serveur. Vérification de la fermeture des sessions après modification et du cloisonnement du journal.
- Dépôt, retenue, restitution et avoir vérifiés localement. Cas de coupure, de reprise, de refus, de plafond et de double soumission testés avec Square simulé.
- Logo converti et intégré au courriel multipartie lors des tests locaux. Aucun logo définitif du client n’a été utilisé.

## À valider avant de recevoir de l’argent

1. Utiliser une application Square du client. Suivre le [guide de configuration](SQUARE.md). Réaliser un parcours complet dans son Sandbox, puis une transaction réelle expressément autorisée.
2. Connecter Twilio avec le compte de l’entreprise et vérifier le SMS sur un numéro de test autorisé. L’acceptation par un fournisseur ne prouve pas la lecture ou la livraison.
3. Valider les quantités du relevé privé et prévoir la mise en service séparée des exemples. Faire confirmer la durée de la demi-journée, les tarifs, les frais et les taxes. Les valeurs actuelles de 4 heures, 5 % par heure commencée et 13 % de taxe sont illustratives.
4. Prévoir les copies hors hébergement, la reprise sur un serveur de secours, les droits effectifs de chaque employé et le rapprochement comptable. Rapprocher les opérations faites hors application et les litiges dans Square.

## Preuves reproductibles

Les commandes `php dev/tests.php`, `php dev/square-tests.php`, `php dev/square-tests.php --company`, `node dev/portal-tests.mjs`, `php dev/channel-tests.php`, `php dev/storage-tests.php` et `php dev/finance-tests.php` exécutent respectivement 59, 53, 54, 127, 37, 74 et 16 contrôles (420 au total) sur des données temporaires. La suite du portail lance un serveur local et teste notamment la connexion, la révocation, la protection des formulaires et les données fictives de la démo. Les appels à Square, au transport de courriel et à Twilio sont simulés dans ces suites. Les essais incluent la signature des notifications, le refus d’un montant différent, une notification en double, les délais de paiement et l’isolement des contrats de démonstration.

Le portail client affiche les factures de la fiche validée. Un lien individuel reste limité à son dossier. Les courriels de groupe nécessitent une confirmation manuelle. Les campagnes automatiques, la synchronisation comptable, la télémétrie Geotab et les paiements Clover sont hors de cette livraison.

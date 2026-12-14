# Vérification de la démo LocationXpress

**13 décembre 2026 · Joomla · Version 1.3.0**

[Gestion](https://locationxpress.ca/gestion/) · [Démo sans compte](https://locationxpress.ca/gestion/demo/) · [Accès du personnel](https://locationxpress.ca/administrator/index.php?option=com_locationxpress#acces) · [Catalogue public](https://locationxpress.ca/index.php?option=com_locationxpress) · [Paiements](https://locationxpress.ca/administrator/index.php?option=com_locationxpress#paiements)

La démo est installée. Le compte Square du client n’est pas connecté. Les courriels, les SMS et les paiements sont simulés sur ce site. Aucun envoi au client ni débit bancaire n’a été effectué pendant ces contrôles.

## Résultat par exigence

| Exigence | État | Vérification et limite |
| --- | --- | --- |
| Accès du personnel | Déployé | Connexion autonome, invitations à usage unique, modification de mot de passe, expiration et désactivation. Gestion des comptes réservée à Joomla. |
| Gestion Square par entreprise | Déployée | Droit accordé au compte invité avant activation, avec ses propres dossiers et son catalogue. Connexion effective du commerçant à valider avec ses clés. |
| Démo sans compte | Déployée | Le menu DEMONSTRATION ouvre un tableau de bord isolé. Deux sessions distinctes testées en ligne. Le catalogue principal reste séparé. |
| Import de l’inventaire | Fonctionnel en démo | CSV et XLSX au comptoir, CSV de test dans la démo publique, lecture des quantités et tarifs, détection de doublons et annulation du lot en cas d’erreur. Aucun export du client fourni. |
| Commande client | Fonctionnel en démo | Conversion soumission → commande → réservation testée. |
| Demi-journée, journée, mois de 28 jours | Fonctionnel en démo | Raccourcis 4 h, 1 jour, 7 jours, 28 jours. Deux cycles successifs testés sans double facture. |
| Confirmation au client | Partiel | Le système prépare le message lors de la réservation. Il sait traiter courriel, SMS ou les deux. Aucun service d’envoi réel validé. |
| Avertissement avant retour | Partiel | Rappel à 5 h puis à 1 h sans réponse. Journal des messages simulés visible sur le serveur. Réception réelle à tester. |
| Prolongation payée | Partiel | Options 4 h et 1 jour selon le stock. Heure de retour modifiée après paiement confirmé. Tests sans débit réel. |
| Facturation | Fonctionnel en démo | Factures périodiques et de retour, solde après paiements, historique par contrat, impression et export. Taux à faire approuver. |
| Soumission envoyée au client | Partiel | Création et envoi simulé de L-1119 pour 158,20 $ avec la génératrice et le perforateur. Lien privé disponible. |
| Liste des réservations et locations en cours | Fonctionnel en démo | 9 réservations et 16 locations actives lors de la vérification. Les compteurs reflètent les dossiers. |
| Inventaire public et demandes | Fonctionnel en démo | Deux articles sélectionnés sur le site et demande enregistrée. Fiche client et soumission préremplies. Le visiteur ne réserve aucun stock. |
| Paiement Square | Intégré, à connecter | Configuration OAuth, choix d’un établissement actif en CAD, activation explicite, vérification des paiements, renouvellement et déconnexion. Tests avec API simulée uniquement. |
| Vente en ligne | Partiel | Création au comptoir puis règlement par lien individuel. Paiement et facture testés en simulation. Aucune boutique publique, conformément à la phase actuelle. |
| Gestion des clients | Fonctionnel en démo | Création, modification, préférences d’avis, historique et état de compte. |
| Retard au pourcentage horaire | Fonctionnel en démo | Calcul au retour, taux appliqué au tarif journalier par heure commencée. Exemple de deux heures facturées pour une heure et une seconde. |
| Couleurs des clients | Fonctionnel en démo | Vert au compte, jaune sur réception, rouge dépôt requis, noir bloqué, gris autre. Contrôle serveur des comptes bloqués. |
| Présentation et téléphone | Fonctionnel en démo | Navigation sombre et orange, recherche, actions rapides, photos, répartition, départs sur 30 jours et alertes. Pas de défilement horizontal constaté sur les vues testées. |

## À valider avant de recevoir de l’argent

1. Utiliser une application Square du client. Suivre le [guide de configuration](SQUARE.md). Réaliser un parcours complet dans son Sandbox, puis une transaction réelle expressément autorisée.
2. Configurer les canaux d’envoi autorisés et en vérifier la réception sur des coordonnées de test. L’acceptation par un fournisseur ne prouve pas la lecture ou la livraison.
3. Remplacer l’inventaire fictif, isoler les données de démonstration et faire confirmer la durée de la demi-journée, les tarifs, les frais et les taxes. Les valeurs actuelles de 4 heures, 5 % par heure commencée et 13 % de taxe sont illustratives.
4. Vérifier les sauvegardes et la reprise, les droits du personnel et le rapprochement comptable. Les remboursements et litiges ultérieurs doivent être suivis séparément dans Square.

## Preuves reproductibles

Les commandes `php dev/tests.php`, `php dev/square-tests.php`, `php dev/square-tests.php --company` et `node dev/portal-tests.mjs` exécutent respectivement 42, 39, 40 et 47 contrôles sur des données temporaires. La suite du portail lance un serveur local et teste notamment la connexion, la révocation, la protection des formulaires et les données fictives de la démo. Les appels au fournisseur de paiement sont simulés localement. Les essais incluent la signature des notifications, le refus d’un montant différent, une notification en double, les délais de paiement et l’isolement des contrats de démonstration.

La feuille de route de la rencontre évoque aussi des intégrations comptables, GPS, marketing et un portail complet par client. Elles ne figurent pas parmi les fonctions livrées dans cette phase. Le lien individuel est limité au dossier concerné.

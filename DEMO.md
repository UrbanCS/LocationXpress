# Présenter LocationXpress en cinq minutes

Ouvrir [la gestion Joomla](https://locationxpress.ca/administrator/index.php?option=com_locationxpress) et [le catalogue public](https://locationxpress.ca/index.php?option=com_locationxpress) dans deux onglets. Garder des coordonnées fictives pour toute la présentation.

## 1. Commencer au comptoir

Montrer les départs, les retours attendus, le matériel en entretien et le nombre d’unités disponibles. Cliquer sur une alerte de retard. Depuis **Clients**, montrer la légende des conditions de paiement.

| Couleur | Condition |
| --- | --- |
| Vert | Facturation au compte |
| Jaune | Paiement sur réception |
| Rouge | Dépôt requis |
| Noir | Compte bloqué |
| Gris | Autre condition |

## 2. Passer du catalogue au devis

Dans **Inventaire** sur le site, sélectionner la génératrice et le marteau perforateur. Ouvrir **Ma demande**, utiliser un nom fictif et une adresse comme `essai@example.invalid`, puis demander le prix pour une journée.

Dans la gestion, ouvrir **Demandes** et choisir **Préparer une soumission**. Le client et les deux produits sont déjà indiqués. Enregistrer la soumission et consulter la **Vue client**. Le bouton d’envoi produit une entrée simulée dans **Communications**.

Un exemple est déjà prêt. Rechercher **L-1119** ou **Atelier du Ruisseau**. Le calcul donne 95 $ + 45 $ + 18,20 $ de taxe de démonstration, soit **158,20 $**. Pour des dates futures, créer un nouveau dossier.

## 3. Réserver et sortir l’équipement

Depuis une soumission à jour, choisir **Transformer en commande**, puis **Réserver**. Une soumission ne bloque aucune unité. Une réservation engage le stock uniquement pendant la période sélectionnée. Essayer une quantité excessive pour montrer le refus, puis revenir à une unité.

Pour un départ immédiat, sélectionner **Nouvelle location**. Choisir un client, un outil disponible et une durée. Comparer les boutons **½ journée**, **1 jour**, **7 jours** et **28 jours**. Enregistrer la location avec un retour futur.

## 4. Tester le rappel et la prolongation

Dans la location active, choisir **Vue client**. Le client peut confirmer le retour, demander un ramassage ou prolonger. Choisir **Prolonger de 4 h** et vérifier le montant et la nouvelle échéance. Choisir **Simuler le paiement**. La date change et un paiement est inscrit au contrat.

En revenant au comptoir, fermer le détail du dossier et actualiser pour voir le nouvel état. Les deux rappels sont prévus à cinq heures puis à une heure du retour si le client ne répond pas.

## 5. Terminer par la facture

Ouvrir **Locations**, choisir le contrat et cliquer sur **Enregistrer le retour**. Le système calcule les frais de retard éventuels et facture le reliquat après les cycles de 28 jours déjà émis. Ouvrir **Facturation**, choisir la pièce et utiliser **Imprimer / PDF**. La fiche client conserve les paiements et le solde.

Pour une vente, passer par **Commandes et devis → Vente**. Choisir un produit disposant d’un stock de vente et ouvrir le lien de paiement individuel. Le catalogue public reste consacré aux demandes d’information.

**Limites de la démo** — Les exemples sont fictifs et les changements persistent. Les opérations de paiement, les courriels et les SMS restent simulés dans la configuration déployée. Éviter toute donnée personnelle réelle.

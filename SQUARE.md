# Connecter le compte Square du client

L’entreprise autorisée ouvre [Paramètres → Paiements](https://locationxpress.ca/gestion/#paiements) avec ses identifiants LocationXpress. Elle peut gérer ses clés, son établissement et sa connexion Square. Les [paiements du site principal](https://locationxpress.ca/administrator/index.php?option=com_locationxpress#paiements) restent sous le contrôle d’un super utilisateur Joomla. Conserver **Simulation** pour la présentation.

Le super utilisateur attribue le droit depuis [Gérer les accès](https://locationxpress.ca/administrator/index.php?option=com_locationxpress#acces) avec **Isoler et autoriser Square**. L’entreprise dispose alors de ses propres exemples, de son catalogue et de ses dossiers. Utiliser uniquement ses liens et ses clés. Le retour d’autorisation de l’entreprise passe par `/gestion/` et exige la même session que la demande d’origine.

## Préparation unique par le propriétaire de l’application

1. Se connecter à la [console développeur Square](https://developer.squareup.com/apps) dans le compte du client et créer ou sélectionner son application dédiée à LocationXpress.
2. Dans LocationXpress, choisir **Paramètres → Paiements → Sandbox → Configurer l’application**. Copier l’URL de redirection OAuth affichée, y compris les paramètres, dans l’environnement Sandbox de la console Square.
3. Pour les notifications immédiates, créer un abonnement Webhooks dans le même environnement. Copier l’URL de notification exacte affichée dans cet espace. Sélectionner `payment.created`, `payment.updated` et `oauth.authorization.revoked`. Saisir la clé de signature dans le champ correspondant. Sans abonnement, la tâche serveur vérifie les paiements en attente toutes les cinq minutes.
4. Dans le formulaire HTTPS de LocationXpress, entrer l’identifiant de l’application et le secret OAuth de ce même environnement. Ces deux éléments sont distincts du mot de passe et du jeton personnel du commerçant. Garder ces valeurs hors des messages, des captures d’écran et du dépôt Git.
5. Refaire ces étapes pour **Production** avec ses propres URL et clés seulement lorsque les essais sont terminés. Les URL varient selon l’environnement et le domaine d’installation.

## Connexion par le commerçant

1. Choisir **Connecter mon compte Square**. Dans le Sandbox, ouvrir au préalable le compte marchand de test canadien. En production, le commerçant s’identifie directement sur Square et approuve les droits demandés.
2. Au retour, vérifier le marchand et cliquer sur **Choisir l’établissement**. La liste propose uniquement les établissements actifs de ce marchand acceptant les paiements par carte en CAD.
3. Activer le Sandbox. Créer un nouveau dossier, ouvrir sa **Vue client**, choisir le solde ou une prolongation et payer avec les données de test Square. Vérifier la date, le reçu, le solde et l’unicité de la transaction. Refaire un essai avec un abandon.
4. Pour ouvrir les paiements réels, sélectionner l’établissement de production, cliquer sur **Activer les paiements réels**, cocher la confirmation et saisir **ACTIVER**. Le personnel doit aussi confirmer chaque création de dossier réel. Cette étape n’a pas été réalisée sur le site de démonstration.

## Remboursements

L’utilisateur doit disposer du droit de remboursement. Dans un dossier payé par Square, sélectionner **Rembourser**, choisir le paiement et vérifier le montant, le motif et l’environnement. Une demande de remboursement de production peut déplacer des fonds réels. Le dépôt de garantie au comptoir est indépendant de ce circuit.

Le serveur conserve la demande et une clé d’idempotence avant de contacter [RefundPayment](https://developer.squareup.com/reference/square/refunds-api/refund-payment). Si Square renvoie un identifiant, la tâche planifiée ou **Vérifier le remboursement** consulte [GetPaymentRefund](https://developer.squareup.com/reference/square/refunds-api/get-payment-refund). L’avoir nécessite un état terminé, le paiement d’origine, l’établissement, le montant et la devise attendus. En cas de réponse incertaine sans identifiant, vérifier dans Square avant de reprendre explicitement la même demande. La tâche ne renvoie jamais automatiquement un ordre de remboursement.

Toute opération effectuée directement sur le tableau de bord Square, notamment les litiges, doit être rapprochée séparément. Les appels aux remboursements ont été vérifiés avec un fournisseur simulé. Faire un essai dans le Sandbox de l’entreprise avant tout usage réel.

## Exploitation

- Les anciens dossiers conservent l’environnement, le commerçant et l’établissement d’origine. Un dossier de démonstration reste simulé. Un dossier réel suspendu ne peut pas être réglé par simulation.
- Le paiement se fait sur la page hébergée par Square. Au retour, le serveur relit la commande et le paiement. Une notification signée peut aussi lancer cette vérification. Seul un paiement terminé, du montant et de la devise attendus, pour la commande et l’établissement attendus, est porté au dossier.
- Après 30 minutes, le serveur tente d’annuler un lien inutilisé dont la commande est ouverte sans paiement. Il maintient la réservation si l’annulation n’est pas confirmée. Dans le dossier, **Vérifier le paiement** permet de reprendre la vérification manuellement.
- **Suspendre les paiements** bloque la création de nouveaux dossiers et les nouveaux paiements Square. Les liens déjà créés restent à vérifier ou à annuler. Le changement d’établissement bloque le règlement des dossiers rattachés à l’ancien établissement jusqu’à sa resélection.
- **Déconnecter** révoque l’autorisation pour l’application dédiée. Les paiements ouverts doivent d’abord être traités. Le code renouvelle les jetons tous les six jours et signale un éventuel refus.
- Les secrets chiffrés restent dans `square.bin` et la clé dans `square.key`, hors de la racine web. Ces fichiers sont propres à chaque espace dans `lx-data/companies/<identifiant>/`, ou dans `lx-data/` pour le site principal. Limiter les droits de lecture et protéger les sauvegardes de ces deux fichiers. La perte de la clé empêche de relire les accès. Le chiffrement ne protège pas contre un accès complet au serveur.

Les références utilisées pour l’intégration sont le [parcours OAuth](https://developer.squareup.com/docs/oauth-api/create-urls-for-square-authorization), la [création de liens de paiement](https://developer.squareup.com/reference/square/checkout-api/create-payment-link) et la [validation des notifications](https://developer.squareup.com/docs/webhooks/step3validate).

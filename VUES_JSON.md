# Compteur de vues sans base de donnees

La cle est le type et le slug du catalogue : `light-novel:mushoku-tensei`,
`web-novel:mushoku-tensei` ou `manga:demon-slayer`. Les types restent distincts.
Les metadonnees envoyees par le navigateur sont ignorees au profit des catalogues.
Seules les oeuvres du catalogue dont la fiche index.html existe sont acceptees.

- `api/log/view.php` : POST JSON `{ "id": "mushoku-tensei", "type": "web-novel" }`.
- `api/log/top-views.php` : GET, reponse `{ "items": [...] }`, dix oeuvres maximum.
- `api/data/views.json` : compteurs cumules et date de la derniere vue comptee.
- `api/data/view-cache.json` : empreintes HMAC temporaires d'IP et cookies, purgees apres expiration.
- `api/data/.views.lock` : verrou stable partage par tous les acces au stockage.

Une vue est comptee par oeuvre toutes les 30 minutes. Une IP identique OU un
cookie identique bloque une nouvelle vue pendant cette fenetre. Les utilisateurs
partageant une IP peuvent donc etre regroupes. Le cookie dedie `novelneko_views`
ne modifie pas la session Discord. Les IP ne sont pas stockees en clair.
Seul REMOTE_ADDR est utilise : les en-tetes de proxy envoyes par le client sont
ignores. Derriere un proxy, configurer la vraie IP au niveau du serveur web pour
eviter de regrouper tous les visiteurs sous l'adresse du proxy.

Les ecritures sont protegees par flock et remplacement atomique du JSON. Le cache
anti-spam est enregistre avant le compteur : en cas de panne entre les deux,
une vue peut ne pas etre comptee, mais les compteurs ne sont pas gonfles.
Un JSON corrompu produit une erreur 503 et n'est jamais remplace silencieusement.
Les fichiers manquants sont initialises automatiquement au premier appel.

Deployer les endpoints, le script view-tracking.js, les fiches modifiees,
index.html, halloween.css et api/data/.htaccess. Le processus PHP doit pouvoir
ecrire dans api/data. La regle Apache .htaccess interdit l'acces public aux
compteurs et au cache ; sur Nginx, interdire /api/data/ dans la configuration.
Ne pas ecraser un views.json contenant deja des compteurs avec le modele vide.
Aucune migration SQL ni configuration de compte Discord n'est necessaire.

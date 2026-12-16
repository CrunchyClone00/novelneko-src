# NovelNeko - 19 octobre 2026

- Ajout des oeuvres les plus vues sur l'accueil, apres les dernieres sorties.
- Classement des dix premieres oeuvres, badges de vues et style Halloween.
- Comptage depuis les fiches Light Novel, Web Novel et Manga uniquement.
- Stockage serveur dans api/data/views.json, sans table ni requete SQL.
- Protection contre les rafraichissements repetes : une vue par oeuvre, IP ou cookie toutes les 30 minutes.
- Verrouillage des fichiers et ecritures atomiques pour les acces simultanes.
- Les titres, images et liens proviennent des catalogues JSON officiels du site.
- Aucun changement de la base, de l'authentification ou de la progression.

Le dossier api/data doit etre accessible en ecriture au processus PHP et protege
contre l'acces web direct. Conserver son .htaccess. Ne pas remplacer views.json
par le fichier vide lors d'une future mise a jour du site.

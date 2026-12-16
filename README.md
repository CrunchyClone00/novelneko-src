# NovelNeko

Site de lecture de light novels, web novels et mangas, en HTML, JavaScript et PHP, sans framework.

- Connexion avec Discord
- Reprise de lecture et page de profil
- Classement des œuvres les plus vues
- Page d'ajout de sorties avec annonce sur Discord

> Les œuvres (PDF, chapitres) ne sont pas fournies. Ajoutez uniquement des contenus que vous avez le droit de diffuser.

## Prérequis

- PHP 8.1 ou plus, avec les extensions `curl`, `pdo_mysql`, `mbstring`, `dom` et `zip`
- MySQL ou MariaDB
- Apache avec les fichiers `.htaccess` activés
- HTTPS (le cookie de session l'exige par défaut)
- Une application créée sur le [portail développeur Discord](https://discord.com/developers/applications)

## ⚙️ Ce qu'il faut changer

### 1. Base de données et Discord

Copiez `api/config/config.example.php` vers `api/config/config.php`, puis remplissez :

| Réglage | À mettre |
|---|---|
| `db.dsn` | Adresse et nom de votre base : `mysql:host=VOTRE_HOTE;port=3306;dbname=VOTRE_BASE;charset=utf8mb4` |
| `db.user` / `db.password` | Identifiants de la base |
| `discord.client_id` / `discord.client_secret` | Portail Discord → OAuth2 |
| `discord.redirect_uri` | `https://VOTRE_DOMAINE/api/auth/discord/callback.php` |
| `discord.guild_id` | ID de votre serveur Discord |
| `discord.bot_token` | Portail Discord → Bot |
| `webhooks.connection_log` | Webhook qui reçoit les visites. Laissez vide pour désactiver |

Ajoutez exactement la même `redirect_uri` dans le portail Discord (OAuth2 → Redirects).

À la connexion, l'utilisateur est ajouté à votre serveur Discord. Le bot doit en être membre et avoir la permission de créer des invitations. Pour désactiver cet ajout, laissez `guild_id` et `bot_token` vides et mettez `scope` à `identify`.

> Si `connection_log` est rempli, l'adresse IP de chaque visiteur est envoyée sur Discord. C'est une donnée personnelle : informez vos visiteurs ou laissez ce réglage vide.

### 2. Page d'ajout de sorties

Créez le fichier `sorties/.env`, sans guillemets autour des valeurs :

```env
WEBHOOK_URL=https://discord.com/api/webhooks/VOTRE_WEBHOOK
ADMIN_PASSWORD=UN_MOT_DE_PASSE_LONG_ET_UNIQUE
```

Dans `sorties/ajouter-sortie.php`, remplacez aussi les ID du tableau `$roles` par ceux des rôles à mentionner sur votre serveur.

La page se trouve à l'adresse `/sorties/ajouter-sortie.php`. Elle ne limite pas les tentatives de mot de passe : ajoutez une protection côté serveur.

### 3. Domaine et liens

| À remplacer | Fichiers |
|---|---|
| `novelneko.fr` | `sitemap.xml`, `downloader/webnovels/*/index.html` |
| Lien d'invitation `discord.gg` | `index.html`, `auth.js`, `assistance/index.html` |
| Sorties affichées à l'accueil | `sorties/sorties.json` |

Dans `downloader/`, les pages Syosetu et NovelFrance appellent l'API avec une adresse complète : sans ce changement, elles utiliseront le site d'origine.

### 4. Tables MySQL

Schéma minimal, reconstitué à partir des requêtes du code :

```sql
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    discord_id VARCHAR(32) NOT NULL UNIQUE,
    username VARCHAR(100) NOT NULL,
    display_name VARCHAR(100) NULL,
    avatar VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE reading_progress (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    work_id VARCHAR(180) NOT NULL,
    work_type ENUM('lightnovel', 'webnovel', 'manga') NOT NULL,
    title VARCHAR(255) NOT NULL,
    cover VARCHAR(1024) NULL,
    chapter INT UNSIGNED NULL,
    tome INT UNSIGNED NULL,
    last_url VARCHAR(1024) NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY user_work (user_id, work_id, work_type),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5. Droits et protection des dossiers

- PHP doit pouvoir écrire dans `api/data/`, `api/log/` et `sorties/sorties.json`.
- `api/log/oauth.log` contient des identifiants Discord. Bloquez son accès en créant `api/log/.htaccess` :

```apache
<FilesMatch "\.log$">
    Require all denied
</FilesMatch>
```

- Sur Nginx, les `.htaccess` sont ignorés : bloquez vous-même `/api/config/`, `/api/data/`, les `.log` et les `.env`.

## Ajouter une œuvre

1. Créez son dossier dans `lightnovels/`, `webnovels/` ou `manga/`, avec un `index.html` et un `cover.jpg`.
2. Ajoutez les contenus :
   - light novel : `volumes/tome1.pdf`, `volumes/tome2.pdf`…
   - web novel : une page `lecture.html` et des fichiers comme `chapters/chapitre_001.txt`
3. Ajoutez l'œuvre au catalogue (`lightnovel.json`, `webnovel.json` ou `manga.json`) :

```json
{
  "title": "Titre de l'œuvre",
  "image": "mon-oeuvre/cover.jpg",
  "link": "mon-oeuvre/",
  "subtitle": "3 volumes"
}
```

## 🔒 À ne jamais publier

- `api/config/config.php`
- `sorties/.env`
- les fichiers `.log`
- le contenu de `api/data/`, sauf son `.htaccess`

Si un secret est publié par erreur, changez-le immédiatement : le supprimer du dépôt ne suffit pas.

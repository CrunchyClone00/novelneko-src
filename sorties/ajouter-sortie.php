<?php
// ====================== CHARGEMENT .ENV ======================
function loadEnv($file) {
    if (!file_exists($file)) {
        die("❌ Fichier .env introuvable !");
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '=') !== false && strpos($line, '#') !== 0) {
            list($key, $value) = explode('=', $line, 2);
            putenv(trim($key) . '=' . trim($value));
            $_ENV[trim($key)] = trim($value);
        }
    }
}

loadEnv(__DIR__ . '/.env');

$webhook_url = $_ENV['WEBHOOK_URL'] ?? null;
$admin_password = $_ENV['ADMIN_PASSWORD'] ?? null;

if (!$webhook_url || !$admin_password) {
    die("❌ Configuration .env incomplète.");
}

// ====================== ROLES DISCORD ======================
$roles = [
    "Light-Novel" => "1489661947069727031",
    "Web-Novel"   => "1489662004259061850",
    "Manga"       => "1489662035544510474",
    // Tu peux en ajouter d'autres ici
];

// ====================== PROTECTION MOT DE PASSE ======================
$entered_password = $_POST['password'] ?? '';

if ($entered_password !== $admin_password) {
    ?>
    <!DOCTYPE html>
    <html lang="fr">
    <head>
        <meta charset="UTF-8">
        <title>Ajouter une sortie - NovelNeko</title>
        <style>
            body { font-family: 'Inter', Arial; background: #0a0a0f; color: #ddd; padding: 40px; text-align: center; }
            input { padding: 12px; width: 320px; background: #1f1f2e; border: 1px solid #0f0; color: white; border-radius: 8px; font-size: 16px; }
            button { padding: 12px 30px; background: #00ffaa; color: black; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; }
            .error { color: #ff6666; margin: 10px 0; }
        </style>
    </head>
    <body>
        <h2>🔐 Accès Administrateur NovelNeko</h2>
        <?php if (!empty($entered_password)) echo "<p class='error'>❌ Mot de passe incorrect.</p>"; ?>
        <form method="POST">
            <input type="password" name="password" placeholder="Mot de passe" required autofocus>
            <br><br>
            <button type="submit">Se connecter</button>
        </form>
    </body>
    </html>
    <?php
    exit;
}

// ====================== TRAITEMENT DU FORMULAIRE ======================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['title'])) {

    $nouvelle = [
        "title"   => trim($_POST['title']),
        "chapter" => trim($_POST['chapter']),
        "date"    => trim($_POST['date']),
        "image"   => trim($_POST['image']),
        "link"    => trim($_POST['link']),
        "badge"   => trim($_POST['badge'])
    ];

    // Validation
    if (empty($nouvelle['title']) || empty($nouvelle['chapter']) || empty($nouvelle['image']) || empty($nouvelle['badge'])) {
        die("❌ Tous les champs sont obligatoires (surtout le badge).");
    }

    // Ajout dans sorties.json
    $file = __DIR__ . '/sorties.json';
    $sorties = file_exists($file) ? json_decode(file_get_contents($file), true) : [];
    array_unshift($sorties, $nouvelle);
    file_put_contents($file, json_encode($sorties, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    // Récupération du rôle à ping
    $role_id = $roles[$nouvelle['badge']] ?? null;
    $ping = $role_id ? "<@&{$role_id}>" : "@everyone";

    // Envoi webhook
    $embed = [
        "title"       => "Nouvelle Sortie sur NovelNeko",
        "description" => "**" . $nouvelle['title'] . "**\n" . $nouvelle['chapter'],
        "color"       => 0x00ffaa,
        "image"       => ["url" => $nouvelle['image']],
        "url"         => $nouvelle['link'] ?: null,
        "timestamp"   => date('c'),
        "footer"      => ["text" => "NovelNeko"]
    ];

    $components = [];
    if (!empty($nouvelle['link'])) {
        $components = [
            [
                "type" => 1,
                "components" => [
                    [
                        "type"  => 2,
                        "style" => 5,
                        "label" => "Lire le chapitre",
                        "url"   => $nouvelle['link']
                    ]
                ]
            ]
        ];
    }

    $data = [
        "content" => $ping,
        "embeds"  => [$embed]
    ];

    if (!empty($components)) {
        $data["components"] = $components;
    }

    $options = [
        "http" => [
            "header"  => "Content-Type: application/json\r\n",
            "method"  => "POST",
            "content" => json_encode($data)
        ]
    ];

    $context = stream_context_create($options);
    @file_get_contents($webhook_url, false, $context);

    ?>
    <?php
}
?>

<!-- ====================== FORMULAIRE ====================== -->
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Ajouter une sortie - NovelNeko</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        html, body {
            height: 100%;
            scrollbar-width: none;
            -ms-overflow-style: none;
            zoom: 90%;
        }
        
        body::-webkit-scrollbar { display: none; }
        
        body {
            font-family: 'Inter', sans-serif;
            color: white;
            background: #000;
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }
        
        .background {
            position: fixed;
            inset: 0;
            background: url('https://wallpapers.com/images/hd/blue-4k-space-nebula-hd-x8cxcv8kv8nifawc.jpg') center/cover no-repeat;
            z-index: -3;
            opacity: 0.4;
        }
        
        .glow-overlay {
            position: fixed;
            inset: 0;
            background: radial-gradient(circle at 50% 40%, rgba(0, 255, 200, 0.15), transparent 60%),
                        radial-gradient(circle at 20% 80%, rgba(100, 200, 255, 0.1), transparent 70%),
                        radial-gradient(circle at 80% 20%, rgba(100, 150, 255, 0.08), transparent 60%);
            z-index: -2;
        }
        
        .blur-layer {
            position: fixed;
            inset: 0;
            backdrop-filter: blur(80px);
            z-index: -1;
        }
        
        .hero {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            padding: 0 5vw;
        }
        
        .hero-content {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 40px;
            max-width: 580px;
            width: 100%;
            animation: fadeInUp 0.8s ease 0.2s both;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .hero-title {
            font-size: clamp(36px, 7vw, 56px);
            font-weight: 800;
            line-height: 1.1;
            background: linear-gradient(90deg, #b0ffd8, #00ffaa);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            letter-spacing: -1px;
            text-shadow: 0 0 30px rgba(176, 255, 216, 0.2);
        }
        
        .form-container {
            background: rgba(15, 15, 35, 0.65);
            border: 1px solid rgba(176, 255, 216, 0.15);
            border-radius: 20px;
            padding: 32px;
            backdrop-filter: blur(10px);
            box-shadow: 0 12px 50px rgba(0, 0, 0, 0.4), inset 0 1px 1px rgba(176, 255, 216, 0.1);
            width: 100%;
            transition: all 0.35s ease;
        }
        
        .form-container:hover {
            border-color: rgba(176, 255, 216, 0.3);
            box-shadow: 0 16px 60px rgba(0, 0, 0, 0.5), inset 0 1px 1px rgba(176, 255, 216, 0.15);
        }
        
        .form-group {
            margin-bottom: 24px;
        }
        
        .form-group:last-child {
            margin-bottom: 0;
        }
        
        label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 10px;
            color: rgba(240, 240, 255, 0.95);
            text-transform: uppercase;
            letter-spacing: 0.8px;
            opacity: 0.9;
        }
        
        input, select {
            width: 100%;
            padding: 12px 16px;
            border: 1.5px solid rgba(176, 255, 216, 0.2);
            border-radius: 12px;
            background: rgba(30, 30, 60, 0.6);
            color: white;
            font-size: 15px;
            font-weight: 500;
            font-family: 'Inter', sans-serif;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            backdrop-filter: blur(10px);
        }
        
        input::placeholder {
            color: rgba(240, 240, 255, 0.4);
            font-weight: 400;
        }
        
        input:hover, select:hover {
            background: rgba(40, 40, 80, 0.8);
            border-color: rgba(176, 255, 216, 0.35);
        }
        
        input:focus, select:focus {
            outline: none;
            background: rgba(50, 50, 100, 0.9);
            border-color: rgba(176, 255, 216, 0.6);
            box-shadow: 0 0 0 3px rgba(176, 255, 216, 0.15);
        }
        
        .submit-btn {
            width: 100%;
            padding: 14px 24px;
            border: none;
            background: linear-gradient(135deg, rgba(0, 255, 200, 0.5), rgba(0, 255, 170, 0.4));
            color: white;
            border-radius: 12px;
            font-size: 15px;
            font-weight: 800;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-transform: uppercase;
            letter-spacing: 0.8px;
            box-shadow: 0 8px 24px rgba(0, 255, 170, 0.3);
            position: relative;
            overflow: hidden;
            font-family: 'Inter', sans-serif;
            border: 1.5px solid rgba(176, 255, 216, 0.4);
            margin-top: 24px;
        }
        
        .submit-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.25), transparent);
            transition: left 0.5s;
        }
        
        .submit-btn:hover:not(:disabled)::before {
            left: 100%;
        }
        
        .submit-btn:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 12px 32px rgba(0, 255, 170, 0.45);
            background: linear-gradient(135deg, rgba(0, 255, 200, 0.6), rgba(0, 255, 170, 0.5));
            border-color: rgba(176, 255, 216, 0.7);
        }
        
        .submit-btn:active:not(:disabled) {
            transform: translateY(0);
        }
        
        /* Style du bouton "Ouvrir la chapitre" */
        .preview-btn {
            width: 100%;
            padding: 12px 16px;
            margin: 12px 0 20px 0;
            background: linear-gradient(135deg, rgba(0, 200, 255, 0.4), rgba(0, 180, 255, 0.3));
            color: white;
            border: 1.5px solid rgba(0, 200, 255, 0.5);
            border-radius: 12px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-family: 'Inter', sans-serif;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            box-shadow: 0 8px 24px rgba(0, 200, 255, 0.2);
        }
        
        .preview-btn:hover:not(:disabled) {
            background: linear-gradient(135deg, rgba(0, 220, 255, 0.5), rgba(0, 200, 255, 0.4));
            border-color: rgba(0, 255, 255, 0.8);
            box-shadow: 0 12px 32px rgba(0, 200, 255, 0.4);
            transform: translateY(-2px);
        }
        
        .preview-btn:active:not(:disabled) {
            transform: translateY(0);
        }
        
        .preview-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            box-shadow: none;
        }
        
        .success-message {
            display: none;
            margin-top: 20px;
            padding: 16px;
            background: rgba(0, 255, 170, 0.12);
            border: 1.5px solid rgba(0, 255, 170, 0.25);
            border-radius: 12px;
            color: #00ffaa;
            font-weight: 700;
            text-align: center;
            animation: slideInUp 0.4s ease;
        }
        
        .success-message.active {
            display: block;
        }
        
        @keyframes slideInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @media (max-width: 600px) {
            .hero {
                padding-top: 120px;
                min-height: auto;
                padding-bottom: 40px;
            }
            
            .form-container {
                padding: 24px;
            }
            
            .hero-title {
                font-size: 32px;
            }
        }
    </style>
    
    <script>
        function openLink() {
            const linkInput = document.getElementById('linkInput');
            const link = linkInput.value.trim();
            
            if (!link) {
                alert('⚠️ Veuillez entrer un lien avant de l\'ouvrir');
                linkInput.focus();
                return;
            }
            
            // Vérifier si le lien commence par http
            const fullLink = link.startsWith('http') ? link : 'https://' + link;
            
            window.open(fullLink, '_blank');
        }
        
        // Désactiver le bouton si le champ est vide
        document.addEventListener('DOMContentLoaded', function() {
            const linkInput = document.getElementById('linkInput');
            const previewBtn = document.querySelector('.preview-btn');
            
            linkInput.addEventListener('input', function() {
                previewBtn.disabled = !this.value.trim();
            });
            
            // État initial
            previewBtn.disabled = !linkInput.value.trim();
        });
    </script>
</head>
<body>
    <div class="background"></div>
    <div class="glow-overlay"></div>
    <div class="blur-layer"></div>

    <section class="hero">
        <div class="hero-content">
            <div>
                <h1 class="hero-title">🎉 Ajouter une sortie</h1>
            </div>

            <div class="form-container">
                <form method="POST">
                    <input type="hidden" name="password" value="<?php echo htmlspecialchars($admin_password); ?>">

                    <div class="form-group">
                        <label>📖 Titre de l'œuvre</label>
                        <input type="text" name="title" required placeholder="Ex: Re:Zero">
                    </div>

                    <div class="form-group">
                        <label>📕 Chapitre / Tome</label>
                        <input type="text" name="chapter" required placeholder="Ex: Chapitre 45">
                    </div>

                    <div class="form-group">
                        <label>📅 Date (AAAA-MM-JJ)</label>
                        <input type="text" name="date" required placeholder="2026-05-23">
                    </div>

                    <div class="form-group">
                        <label>🖼️ Lien de l'image</label>
                        <input type="text" name="image" required placeholder="https://exemple.com/image.jpg">
                    </div>

                    <div class="form-group">
                        <label>🔗 Lien vers la page</label>
                        <input type="text" name="link" id="linkInput" placeholder="https://exemple.com">
                        <button type="button" class="preview-btn" onclick="openLink()">
                            🔗 Ouvrir la chapitre
                        </button>
                    </div>

                    <div class="form-group">
                        <label>🏷️ Catégorie (Badge)</label>
                        <select name="badge" required>
                            <option value="">-- Choisir une catégorie --</option>
                            <option value="Light-Novel">Light-Novel</option>
                            <option value="Web-Novel">Web-Novel</option>
                            <option value="Manga">Manga</option>
                        </select>
                    </div>

                    <button type="submit" class="submit-btn">✨ Ajouter + Envoyer avec Ping</button>
                </form>
            </div>
        </div>
    </section>
</body>
</html>

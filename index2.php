<?php
declare(strict_types=1);

/*
 * VOANH ACADEMY — Portail privé v9 (index2.php : thème gris sombre, QCM d'affinage partout — même après l'étude, cours générés automatiquement dès la 3e question par les 10 clés API en parallèle, 5 analyses parallèles dont culture générale et analyses inventées par l'IA, onglet Réglages retiré · création collective de vibe coding)
 * PHP 8.1+ / PDO SQLite / cURL / OpenSSL
 *
 * CLÉS API (recommandé sur Hostinger) : créez un fichier .env HORS de public_html, par ex. :
 *   /home/uXXXX/domains/votre-domaine.tld/.env      (le dossier qui contient public_html)
 * contenu :
 *   AGNES_API_KEY_1=agne_xxxxx
 *   AGNES_API_KEY_2=agne_yyyyy
 *   ... jusqu'à AGNES_API_KEY_10
 *   ADMIN_PASSWORD_HASH='$2y$12$....'        (facultatif)
 * Le fichier est cherché dans les 4 dossiers parents de ce script. Les clés ne sont jamais envoyées au navigateur.
 */
date_default_timezone_set('Europe/Paris');
session_name('voanh_academy');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']),
    'httponly' => true, 'samesite' => 'Lax'
]);
session_start();

/* ---------- .env (hors public_html) ---------- */
function load_env(): array {
    static $env = null;
    if ($env !== null) return $env;
    $env = [];
    $cands = [];
    $custom = getenv('AGNES_ENV_FILE');
    if ($custom) $cands[] = $custom;
    $d = __DIR__;
    for ($i = 0; $i < 4; $i++) { $nd = dirname($d); if ($nd === $d) break; $d = $nd; $cands[] = $d.'/.env'; }
    foreach ($cands as $f) {
        if (!is_file($f) || !is_readable($f)) continue;
        $GLOBALS['ENV_PATH'] = $f;
        foreach (file($f, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            if (str_starts_with($line, 'export ')) $line = substr($line, 7);
            $p = strpos($line, '=');
            if ($p === false) continue;
            $k = trim(substr($line, 0, $p)); $v = trim(substr($line, $p + 1));
            if (strlen($v) >= 2 && (($v[0] === '"' && substr($v, -1) === '"') || ($v[0] === "'" && substr($v, -1) === "'"))) $v = substr($v, 1, -1);
            else $v = preg_replace('/\s+#.*$/', '', $v);
            if ($k !== '') $env[$k] = $v;
        }
        break;
    }
    return $env;
}
function env_get(string $k, ?string $default = null): ?string {
    $e = load_env();
    if (isset($e[$k]) && $e[$k] !== '') return $e[$k];
    $v = getenv($k);
    return ($v !== false && $v !== '') ? $v : $default;
}
function env_keys(): array {
    $vars = load_env();
    foreach (['AGNES_API_KEYS','AGNES_KEYS'] as $n) { $v = getenv($n); if ($v !== false && !isset($vars[$n])) $vars[$n] = $v; }
    for ($i = 1; $i <= 10; $i++) foreach (["AGNES_API_KEY_$i","AGNES_KEY_$i"] as $n) { $v = getenv($n); if ($v !== false && !isset($vars[$n])) $vars[$n] = $v; }
    $keys = [];
    foreach ($vars as $name => $val) {
        if (!preg_match('/^(AGNES_)?(API_)?KEYS?(_?\d+)?$/i', (string)$name)) continue;
        foreach (preg_split('/[\s,;]+/', (string)$val) ?: [] as $k) if (strlen($k) >= 8) $keys[] = $k;
    }
    return array_slice(array_values(array_unique($keys)), 0, 10);
}

/* [ADDON] require_once __DIR__.'/addon_ia.php'; — brancher un autre fournisseur d'IA, un routeur de modèles ou des agents spécialisés */

$CONFIG = [
    'base_url'     => env_get('AGNES_BASE_URL', 'https://apihub.agnes-ai.com/v1'),
    'text_model'   => env_get('AGNES_TEXT_MODEL', 'agnes-3.0-flash'),
    'data_dir'     => __DIR__ . '/data',
    'db_path'      => __DIR__ . '/data/agnesref.db',
    'keys_file'    => __DIR__ . '/data/keys.enc',
    'offset_file'  => __DIR__ . '/data/offset.txt',
    'review_days'  => 7,
    'min_cover'    => 50,
    'min_messages' => 6,
];

/* [ADDON] require_once __DIR__.'/addon_config.php'; — options IA supplémentaires, constantes et fonctionnalités à activer plus tard */

const DOMAINS = [
    'identite'      => 'Qui vous êtes',
    'objectifs'     => 'Ce que vous voulez',
    'competences'   => 'Ce que vous savez faire',
    'experience'    => 'Parcours & projets',
    'outils'        => 'Outils & matériel',
    'apprentissage' => 'Façon d’apprendre',
    'disponibilite' => 'Temps & contraintes',
    'attentes'      => 'Résultats attendus',
];

/* [ADDON] require_once __DIR__.'/addon_formulaires.php'; — champs de profil et questions d'entretien supplémentaires (à fusionner dans DOMAINS / PROFILE_FIELDS) */
const DIMS = [
    'technique'    => 'Maîtrise technique',
    'raisonnement' => 'Analyse & logique',
    'creativite'   => 'Créativité',
    'communication'=> 'Expression & communication',
    'autonomie'    => 'Autonomie',
    'motivation'   => 'Motivation & clarté du projet',
    'perseverance' => 'Persévérance & résilience',
    'organisation' => 'Organisation & rigueur',
];
const DIMS_SHORT = [
    'technique'=>'Technique','raisonnement'=>'Logique','creativite'=>'Créativité','communication'=>'Expression',
    'autonomie'=>'Autonomie','motivation'=>'Motivation','perseverance'=>'Persévérance','organisation'=>'Rigueur',
];
const PROFILE_FIELDS = [
    'prenom'=>'Prénom','situation'=>'Situation actuelle','objectifs'=>'Objectifs','resultats_attendus'=>'Résultats attendus',
    'competences'=>'Compétences déclarées','competences_verifiees'=>'Compétences vérifiées en entretien','experience'=>'Expérience','outils'=>'Outils utilisés',
    'materiel'=>'Matériel & environnement','projets'=>'Projets','contraintes'=>'Contraintes','disponibilite'=>'Disponibilité',
    'preferences_apprentissage'=>'Préférences d’apprentissage','motivations'=>'Motivations','blocages'=>'Difficultés identifiées',
    'echeance'=>'Échéance','budget_indicatif'=>'Budget indicatif','niveau_estime'=>'Niveau estimé','prochaines_etapes'=>'Prochaines étapes suggérées',
    'points_a_clarifier'=>'Points à clarifier','synthese'=>'Synthèse',
];
const CORE_FIELDS = ['situation','objectifs','resultats_attendus','competences','experience','outils','projets','contraintes','disponibilite','preferences_apprentissage','motivations','echeance','niveau_estime','synthese'];
const STATUSES = ['brouillon','en_attente','en_analyse','reponse_prete'];
/* [ADDON] require_once __DIR__.'/addon_entretien.php'; — parcours d'entretien personnalisé par le professeur (remplace INTERVIEW) */
const INTERVIEW = [
    ['q'=>"Quel est votre nom et votre prénom ?", 'qcm'=>["Mon prénom seul", "Prénom et nom", "Un pseudonyme"]],
    ['q'=>"Quelle est votre niche aujourd'hui, et où en êtes-vous ?", 'qcm'=>["Influence / réseaux sociaux", "Programmation vibe coding", "Art et création", "Je démarre de zéro"]],
    ['q'=>"Quelle est votre plus grande réussite actuelle ?", 'qcm'=>["Une création concrète", "Une reconnaissance", "Un revenu", "Un dépassement personnel"]],
    ['q'=>"Dans la vitrine de l'académie, qu'est-ce que vous voulez maîtriser en premier ?", 'qcm'=>["Créer des images IA en bulk", "Écrire avec l'IA (txt2txt)", "Faire des vidéos et films IA", "Créer mes propres codes sources"]],
    ['q'=>"C'est quoi votre priorité : monétiser, faire des vidéos IA gratuites, créer des images IA ?", 'qcm'=>["Gagner de l'argent", "Créer des vidéos IA", "Créer des images IA", "Apprendre l'IA à fond"]],
    ['q'=>"Qui sont vos clients ?", 'qcm'=>["Des particuliers", "Des entreprises", "Ma communauté / mes abonnés", "Je les découvre avec vous"]],
    ['q'=>"Voulez-vous militer avec l'IA ?", 'qcm'=>["Essentiel, c'est ma mission", "Un bonus si ça rapporte", "Pas ma priorité"]],
    ['q'=>"Quelle est votre spécialité pro, vos super savoir-faire ?", 'qcm'=>["Créer du contenu", "Technique / code", "Art / design", "Vendre / convaincre"]],
    ['q'=>"Vous voulez gagner combien en 1 mois, et en 1 an ?", 'qcm'=>["Mes premiers 100 €, puis un salaire", "500 à 1 000 €/ mois, puis une entreprise", "1 000 à 3 000 €/mois, puis une équipe", "D'abord apprendre, l'argent suivra"]],
    ['q'=>"Comment vous voulez faire ?", 'qcm'=>["Des tutoriels de A à Z", "Les bases d'abord", "Aller vite grâce à l'IA", "Des formations vidéo IA"]],
];
const SAVOIR_FAIRE =
    "PHP, SQLite, HTML, AJAX, JavaScript en vibe coding : des codes sources HTML/AJAX universels qui tournent dans le navigateur (base de données locale Chrome), sans serveur ni frais. ".
    "Clés API gratuites Agnes AI et FreeLLM API (freeapillm) : des milliards de tokens de calcul gratuit, 10 clés qui travaillent en parallèle avec leur propre RPM. ".
    "Génération d'images en bulk : 100 000 images par jour gratuitement, et un générateur dans 4000 styles d'artistes différents. ".
    "IA maîtrisée : txt2txt, img2txt, txt2img, txt2code, code2txt. ".
    "Formations vidéo IA de niveau professionnel (Google Flow) : scénario de grand scénariste, réalisation, dialogues, montage, musique de film, bruitage, image, étalonnage, effets spéciaux. ".
    "Le fondateur Laurent Vo Anh : 150 000 abonnés TikTok, plus de 100 codes sources publiés par trimestre sur github.com/LaurentVoanhcool et github.com/LaurentVoanhofficiel-jpg. ".
    "Des codes sources pour un site web 100 % vidéo interactive et navigable pour 1 million d'utilisateurs sans frais de bande passante, des outils pour faire des films, des images en bulk, et bien plus. ".
    "Mission : former des millions d'utilisateurs au vibe coding, créer collectivement humains + IA : chacun ajoute son bloc open source puis vend ses prestations, formations et services.";

const CAPACITES =
    "txt2txt, img2txt, txt2img, txt2code, code2txt ; images en bulk (100 000 par jour, 4000 styles d'artistes) ; films et vidéos IA de niveau Google Flow (scénario, réalisation, dialogues, montage, musique de film, bruitage, étalonnage, effets spéciaux) ; codes sources HTML/AJAX universels avec base de données locale Chrome, sans serveur ; clés API gratuites Agnes AI et FreeLLM API (milliards de tokens, 10 clés en parallèle) ; sites web 100 % vidéo interactive et navigable pour 1 million d'utilisateurs sans frais de bande passante ; monétisation d'une communauté (méthode du fondateur : 150 000 abonnés TikTok, plus de 100 codes sources par trimestre sur github.com/LaurentVoanhcool et LaurentVoanhofficiel-jpg).";

const REFINE_QCMS = [
    'identite'      => ['question'=>"Pour affiner votre profil :", 'options'=>["Je travaille seul", "En équipe / en famille", "Étudiant ou en reconversion", "Je fonde quelque chose"]],
    'objectifs'     => ['question'=>"Pour préciser votre objectif :", 'options'=>["Vendre un service", "Vendre une formation", "Vendre un produit numérique", "Devenir une référence de ma niche"]],
    'competences'   => ['question'=>"Pour cerner votre niveau :", 'options'=>["Je débute tout", "Je bricole déjà", "Je suis autonome", "Je suis expert"]],
    'experience'    => ['question'=>"Pour situer votre parcours :", 'options'=>["Premier projet en cours", "Quelques projets finis", "Beaucoup de projets", "J'en vis déjà"]],
    'outils'        => ['question'=>"Votre équipement :", 'options'=>["Téléphone seul", "Téléphone + PC", "PC puissant", "J'ai des serveurs"]],
    'apprentissage' => ['question'=>"Votre format de cours préféré :", 'options'=>["Tuto pas-à-pas", "Vidéo courte", "Exercices corrigés", "Projet réel guidé"]],
    'disponibilite' => ['question'=>"Votre temps disponible :", 'options'=>["Moins d'1 h par jour", "1 à 2 h par jour", "3 à 5 h par jour", "Temps plein"]],
    'attentes'      => ['question'=>"Votre priorité de résultat :", 'options'=>["Gagner mes premiers €", "Créer du contenu en masse", "Automatiser mon travail", "Apprendre à tout faire"]],
];
const CULTURE = "Histoire des idées et des techniques, culture du cinéma et de l'image, écriture et storytelling, économie et monétisation, marketing et réseaux sociaux, psychologie de l'apprentissage, sciences et méthode expérimentale, droit numérique et éthique de l'IA, culture du code et de l'open source, art et grands mouvements artistiques.";


if (!is_dir($CONFIG['data_dir']) && !mkdir($CONFIG['data_dir'], 0750, true) && !is_dir($CONFIG['data_dir'])) { http_response_code(500); exit('Impossible de créer le dossier de données.'); }
@chmod($CONFIG['data_dir'], 0750);
if (!file_exists($CONFIG['data_dir'].'/.htaccess')) @file_put_contents($CONFIG['data_dir'].'/.htaccess', "Require all denied\nDeny from all\nOptions -Indexes\n");
if (!file_exists($CONFIG['data_dir'].'/index.html')) @file_put_contents($CONFIG['data_dir'].'/index.html', '');

function app_secret(): string {
    $file = __DIR__.'/data/app.secret';
    if (!is_file($file)) { file_put_contents($file, base64_encode(random_bytes(32)), LOCK_EX); @chmod($file, 0600); }
    $d = base64_decode((string)file_get_contents($file), true);
    return $d !== false && strlen($d) === 32 ? $d : hash('sha256', __FILE__, true);
}
/* [ADDON] require_once __DIR__.'/addon_export.php'; — sauvegarde, restauration et export des bases */
function db(): PDO {
    static $pdo = null; global $CONFIG;
    if ($pdo instanceof PDO) return $pdo;
    $pdo = new PDO('sqlite:'.$CONFIG['db_path'], null, null, [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false
    ]);
    $pdo->exec('PRAGMA journal_mode=WAL'); $pdo->exec('PRAGMA foreign_keys=ON'); $pdo->exec('PRAGMA busy_timeout=5000');
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT, public_id TEXT NOT NULL UNIQUE,
        email TEXT NOT NULL COLLATE NOCASE UNIQUE, phone TEXT DEFAULT '',
        password_hash TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
        profile_json TEXT NOT NULL DEFAULT '{}', profile_summary TEXT NOT NULL DEFAULT '',
        profile_completeness INTEGER NOT NULL DEFAULT 0, last_seen TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
        role TEXT NOT NULL CHECK(role IN ('user','assistant')), content TEXT NOT NULL, created_at TEXT NOT NULL,
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_messages_user ON messages(user_id,id)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS events (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, event_type TEXT NOT NULL,
        details TEXT NOT NULL DEFAULT '{}', created_at TEXT NOT NULL,
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (name TEXT PRIMARY KEY, value TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS courses (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, ckey TEXT NOT NULL, title TEXT NOT NULL,
        summary_json TEXT NOT NULL DEFAULT '{}', chapters_json TEXT NOT NULL DEFAULT '[]', created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
        UNIQUE(user_id,ckey), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS course_msgs (
        id INTEGER PRIMARY KEY AUTOINCREMENT, course_id INTEGER NOT NULL, user_id INTEGER NOT NULL,
        role TEXT NOT NULL CHECK(role IN ('user','assistant')), content TEXT NOT NULL, created_at TEXT NOT NULL,
        FOREIGN KEY(course_id) REFERENCES courses(id) ON DELETE CASCADE)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS submissions (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, title TEXT NOT NULL, niche TEXT NOT NULL DEFAULT '',
        code TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL,
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_prompts (
        id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, content TEXT NOT NULL,
        created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS prompt_results (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, prompt_id INTEGER, title TEXT NOT NULL,
        content TEXT NOT NULL, created_at TEXT NOT NULL,
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)");
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    $add = ['status'=>"TEXT NOT NULL DEFAULT 'brouillon'", 'submitted_at'=>'TEXT', 'due_at'=>'TEXT', 'reviewed_at'=>'TEXT',
            'admin_note'=>"TEXT NOT NULL DEFAULT ''", 'coverage_json'=>"TEXT NOT NULL DEFAULT '{}'",
            'scores_json'=>"TEXT NOT NULL DEFAULT '{}'", 'insights_json'=>"TEXT NOT NULL DEFAULT '{}'", 'courses_json'=>"TEXT NOT NULL DEFAULT '[]'",
            'user_keys'=>"TEXT NOT NULL DEFAULT ''", 'course_feedback'=>"TEXT NOT NULL DEFAULT ''"];
    foreach ($add as $c=>$def) if (!in_array($c, $cols, true)) $pdo->exec("ALTER TABLE users ADD COLUMN $c $def");
    return $pdo;
}
function now_sql(): string { return date('Y-m-d H:i:s'); }
function json_out(array $data, int $status=200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store, private');
    echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
function input_json(): array { $d = json_decode(file_get_contents('php://input') ?: '', true); return is_array($d) ? $d : $_POST; }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return (string)$_SESSION['csrf']; }
function csrf_check(array $data): void {
    $t = (string)($data['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!$t || !hash_equals((string)($_SESSION['csrf'] ?? ''), $t)) json_out(['ok'=>false,'error'=>'Session expirée. Rechargez la page.'], 419);
}
function fetch_user(int $id): ?array { $q = db()->prepare('SELECT * FROM users WHERE id=?'); $q->execute([$id]); return $q->fetch() ?: null; }
function current_user(): ?array { return empty($_SESSION['uid']) ? null : fetch_user((int)$_SESSION['uid']); }
function require_user(): array { $u = current_user(); if (!$u) json_out(['ok'=>false,'error'=>'Veuillez vous connecter.'], 401); return $u; }
function log_event(?int $uid, string $type, array $details=[]): void {
    db()->prepare('INSERT INTO events(user_id,event_type,details,created_at) VALUES(?,?,?,?)')
        ->execute([$uid,$type,json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),now_sql()]);
}
function safe_text(string $v, int $max=10000): string { $v = trim($v); return mb_strlen($v) > $max ? mb_substr($v, 0, $max) : $v; }

/* ---------- Clés : .env prioritaire, sinon fichier chiffré ---------- */
function encrypt_keys(array $keys): string {
    $iv = random_bytes(12); $tag = '';
    $c = openssl_encrypt(json_encode(array_values($keys)), 'aes-256-gcm', app_secret(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($c === false) throw new RuntimeException('Chiffrement des clés impossible.');
    return base64_encode($iv.$tag.$c);
}
function decrypt_keys(): array {
    global $CONFIG;
    if (!is_file($CONFIG['keys_file'])) return [];
    $raw = base64_decode((string)file_get_contents($CONFIG['keys_file']), true);
    if ($raw === false || strlen($raw) < 28) return [];
    $plain = openssl_decrypt(substr($raw,28), 'aes-256-gcm', app_secret(), OPENSSL_RAW_DATA, substr($raw,0,12), substr($raw,12,16));
    $keys = json_decode((string)$plain, true);
    return is_array($keys) ? array_values(array_filter($keys,'is_string')) : [];
}
function get_keys(): array { $e = env_keys(); return $e ?: decrypt_keys(); }
function user_keys_of(array $u): array {
    $raw = (string)($u['user_keys'] ?? '');
    if ($raw === '') return [];
    $bin = base64_decode($raw, true);
    if ($bin === false || strlen($bin) < 28) return [];
    $plain = openssl_decrypt(substr($bin, 28), 'aes-256-gcm', app_secret(), OPENSSL_RAW_DATA, substr($bin, 0, 12), substr($bin, 12, 16));
    $keys = json_decode((string)$plain, true);
    $out = [];
    if (is_array($keys)) foreach ($keys as $k) if (is_string($k) && strlen(trim($k)) >= 8) $out[] = trim($k);
    return array_slice(array_values(array_unique($out)), 0, 20);
}
function is_rude(string $m): bool {
    if (mb_strlen($m) > 500) return false;
    $low = mb_strtolower($m);
    foreach (['connard','connarde','salope','pute','enculé','encule','fdp','ntm','bâtard','batard','ducon','va te faire','vas te faire','nique','ta gueule','suicide','crève','creve','kys','ordure','je vais te','on va te','on te'] as $w)
        if (preg_match('~\b'.preg_quote($w, '~').'~iu', $low)) return true;
    return false;
}

/* ---------- Profil, couverture, scores, état ---------- */
function clean_profile(array $p): array {
    $out = [];
    foreach (array_keys(PROFILE_FIELDS) as $k) {
        if (!isset($p[$k])) continue;
        $v = $p[$k];
        if (is_array($v)) $v = implode(' ; ', array_map(fn($x)=>is_scalar($x)?(string)$x:json_encode($x,JSON_UNESCAPED_UNICODE), $v));
        $v = safe_text((string)$v, 3000);
        if ($v !== '') $out[$k] = $v;
    }
    return $out;
}
function clean_coverage(array $c, array $base=[]): array {
    $out = [];
    foreach (array_keys(DOMAINS) as $d) {
        $old = (int)($base[$d] ?? 0);
        $new = isset($c[$d]) && is_numeric($c[$d]) ? max(0, min(100, (int)$c[$d])) : 0;
        $out[$d] = max($old, $new);
    }
    return $out;
}
function clean_scores(array $new, array $old=[]): array {
    $out = [];
    foreach (array_keys(DIMS) as $d) {
        $n = $new[$d] ?? null;
        if (is_array($n) && isset($n['score']) && is_numeric($n['score'])) {
            $out[$d] = ['score'=>max(0,min(100,(int)$n['score'])), 'confidence'=>max(0,min(100,(int)($n['confidence'] ?? 30))), 'evidence'=>safe_text((string)($n['evidence'] ?? ''), 260)];
        } elseif (isset($old[$d]) && is_array($old[$d])) $out[$d] = $old[$d];
    }
    return $out;
}
function clean_list($v, int $max=5, int $len=220): array {
    if (!is_array($v)) return [];
    $o = []; foreach ($v as $x) { if (is_scalar($x) && trim((string)$x) !== '') $o[] = safe_text((string)$x, $len); if (count($o) >= $max) break; }
    return $o;
}
function clean_score_field($v, ?int $old = null): int {
    return is_numeric($v) ? max(0, min(100, (int)$v)) : (int)($old ?? 0);
}
function clean_opp_pairs($list, int $max, int $len, array $keys): array {
    $o = [];
    if (is_array($list)) foreach ($list as $x) {
        if (!is_array($x)) continue;
        $row = [];
        foreach ($keys as $k) $row[$k] = safe_text((string)($x[$k] ?? ''), $k === 'contenu' ? 1200 : $len);
        if (trim(implode('', $row)) !== '') $o[] = $row;
        if (count($o) >= $max) break;
    }
    return $o;
}
function clean_opportunite(array $n, array $old=[]): array {
    $o = is_array($old['opportunite'] ?? null) ? $old['opportunite'] : [];
    foreach (['success_chance','force_marche','tendance'] as $k)
        if (isset($n[$k]) && is_numeric($n[$k])) $o[$k] = clean_score_field($n[$k], $o[$k] ?? null);
    if (isset($n['marche_commentaire']) && is_scalar($n['marche_commentaire']) && trim((string)$n['marche_commentaire']) !== '') $o['marche_commentaire'] = safe_text((string)$n['marche_commentaire'], 700);
    if (is_array($n['orthographe'] ?? null)) {
        $or = is_array($o['orthographe'] ?? null) ? $o['orthographe'] : [];
        if (isset($n['orthographe']['score']) && is_numeric($n['orthographe']['score'])) $or['score'] = clean_score_field($n['orthographe']['score'], $or['score'] ?? null);
        if (($f = clean_opp_pairs($n['orthographe']['fautes'] ?? null, 8, 120, ['mot','correction','frequence']))) $or['fautes'] = $f;
        if ($or) $o['orthographe'] = $or;
    }
    if (is_array($n['vocabulaire'] ?? null)) {
        $v = is_array($o['vocabulaire'] ?? null) ? $o['vocabulaire'] : [];
        foreach (['mots_total','mots_uniques'] as $k) if (isset($n['vocabulaire'][$k]) && is_numeric($n['vocabulaire'][$k])) $v[$k] = max(0, min(100000, (int)$n['vocabulaire'][$k]));
        if (isset($n['vocabulaire']['registre']) && is_scalar($n['vocabulaire']['registre']) && trim((string)$n['vocabulaire']['registre']) !== '') $v['registre'] = safe_text((string)$n['vocabulaire']['registre'], 120);
        if (($t = clean_list($n['vocabulaire']['top_terms'] ?? null, 10, 60))) $v['top_terms'] = $t;
        if ($v) $o['vocabulaire'] = $v;
    }
    foreach (['cout_estime','concurrence','gratuite'] as $k)
        if (isset($n[$k]) && is_scalar($n[$k]) && trim((string)$n[$k]) !== '') $o[$k] = safe_text((string)$n[$k], 700);
    if (isset($n['potentiel']) && is_numeric($n['potentiel'])) $o['potentiel'] = clean_score_field($n['potentiel'], $o['potentiel'] ?? null);
    if (($e = clean_list($n['employeurs'] ?? null, 8, 120))) $o['employeurs'] = $e;
    if (($r = clean_opp_pairs($n['radiographies_ia'] ?? null, 4, 1200, ['titre','contenu']))) $o['radiographies_ia'] = $r;
    if (($r = clean_opp_pairs($n['culture_generale'] ?? null, 6, 500, ['domaine','pourquoi','a_apprendre']))) $o['culture_generale'] = $r;
    if (($r = clean_opp_pairs($n['analyses_ia'] ?? null, 4, 1200, ['titre','contenu']))) $o['analyses_ia'] = $r;
    if (($p = clean_opp_pairs($n['parcours_reussite'] ?? null, 6, 300, ['etape','detail']))) $o['parcours_reussite'] = $p;
    if (is_array($n['memoire'] ?? null)) {
        $m = is_array($o['memoire'] ?? null) ? $o['memoire'] : [];
        if (($c = clean_list($n['memoire']['categories'] ?? null, 4, 80))) $m['categories'] = $c;
        if (($p = clean_opp_pairs($n['memoire']['maitres'] ?? null, 3, 400, ['nom','conseil']))) $m['maitres'] = $p;
        if (($p = clean_opp_pairs($n['memoire']['staff'] ?? null, 4, 300, ['role','besoin','apport']))) $m['staff'] = $p;
        if (isset($n['memoire']['chef']) && is_scalar($n['memoire']['chef']) && trim((string)$n['memoire']['chef']) !== '') $m['chef'] = safe_text((string)$n['memoire']['chef'], 600);
        if ($m) $o['memoire'] = $m;
    }
    return $o;
}
function clean_insights(array $n, array $old=[]): array {
    $o = $old;
    if (($f = clean_list($n['forces'] ?? null))) $o['forces'] = $f;
    if (($a = clean_list($n['axes_progres'] ?? null))) $o['axes_progres'] = $a;
    foreach (['style_apprentissage'=>240,'niveau_global'=>200,'resume'=>900,'next_focus'=>40] as $k=>$len)
        if (isset($n[$k]) && is_scalar($n[$k]) && trim((string)$n[$k]) !== '') $o[$k] = safe_text((string)$n[$k], $len);
    $o['opportunite'] = clean_opportunite(is_array($n['opportunite'] ?? null) ? $n['opportunite'] : [], $o);
    return $o;
}
function coverage_avg(array $c): int { $s = 0; foreach (array_keys(DOMAINS) as $d) $s += (int)($c[$d] ?? 0); return (int)round($s / count(DOMAINS)); }
function profile_fields_pct(array $p): int { $n = 0; foreach (CORE_FIELDS as $f) if (!empty($p[$f])) $n++; return (int)round($n / count(CORE_FIELDS) * 100); }
function overall_completeness(array $p, array $c): int { return (int)round(0.65 * coverage_avg($c) + 0.35 * profile_fields_pct($p)); }
function user_message_count(int $uid): int { $q = db()->prepare("SELECT COUNT(*) FROM messages WHERE user_id=? AND role='user'"); $q->execute([$uid]); return (int)$q->fetchColumn(); }
function jd(?string $s): array { $v = json_decode($s ?: '', true); return is_array($v) ? $v : []; }
function user_state(array $u): array {
    global $CONFIG;
    $profile = jd($u['profile_json'] ?? ''); $cov = clean_coverage(jd($u['coverage_json'] ?? ''));
    $days = null;
    if (!empty($u['due_at'])) $days = max(0, (int)ceil((strtotime($u['due_at']) - time()) / 86400));
    $count = user_message_count((int)$u['id']); $avg = coverage_avg($cov);
    $q = db()->prepare('SELECT ckey,title,updated_at FROM courses WHERE user_id=? ORDER BY updated_at DESC'); $q->execute([(int)$u['id']]);
    $q2 = db()->prepare('SELECT id,title,niche,created_at FROM submissions WHERE user_id=? ORDER BY id DESC LIMIT 20'); $q2->execute([(int)$u['id']]);
    return [
        'public_id'=>$u['public_id'], 'email'=>$u['email'], 'phone'=>$u['phone'], 'created_at'=>$u['created_at'],
        'status'=>in_array($u['status'] ?? '', STATUSES, true) ? $u['status'] : 'brouillon', 'submitted_at'=>$u['submitted_at'], 'due_at'=>$u['due_at'], 'days_left'=>$days,
        'admin_note'=>$u['admin_note'] ?? '', 'profile'=>$profile, 'coverage'=>$cov, 'coverage_avg'=>$avg,
        'scores'=>clean_scores(jd($u['scores_json'] ?? '')), 'insights'=>jd($u['insights_json'] ?? ''),
        'courses'=>jd($u['courses_json'] ?? '[]'), 'my_courses'=>$q->fetchAll(),
        'completeness'=>overall_completeness($profile, $cov), 'messages_count'=>$count, 'interview_step'=>min($count, 11),
        'can_submit'=>($avg >= $CONFIG['min_cover'] && $count >= $CONFIG['min_messages']),
        'min_cover'=>$CONFIG['min_cover'], 'min_messages'=>$CONFIG['min_messages'], 'review_days'=>$CONFIG['review_days'],
        'user_keys_count'=>count(user_keys_of($u)),
        'submissions'=>$q2->fetchAll(),
    ];
}
function save_analysis(int $uid, array $profile, array $cov, array $scores, array $insights): void {
    db()->prepare('UPDATE users SET profile_json=?,profile_summary=?,coverage_json=?,scores_json=?,insights_json=?,profile_completeness=?,updated_at=? WHERE id=?')
        ->execute([json_encode($profile, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), (string)($profile['synthese'] ?? ''),
                   json_encode($cov), json_encode($scores, JSON_UNESCAPED_UNICODE), json_encode($insights, JSON_UNESCAPED_UNICODE),
                   overall_completeness($profile, $cov), now_sql(), $uid]);
}
function load_history(int $uid, int $limit=40): array {
    $q = db()->prepare('SELECT role,content FROM messages WHERE user_id=? ORDER BY id DESC LIMIT '.(int)$limit); $q->execute([$uid]);
    return array_reverse($q->fetchAll());
}

/* ---------- Moteur IA parallèle (toutes les clés en même temps) ---------- */
function extract_content(string|false $body, int $http): ?string {
    if ($body === false || $http < 200 || $http >= 300) return null;
    $d = json_decode($body, true); if (!is_array($d)) return null;
    $c = $d['choices'][0]['message']['content'] ?? $d['output_text'] ?? $d['content'] ?? null;
    if (is_array($c)) $c = implode("\n", array_map(fn($x)=>is_string($x)?$x:($x['text']??''), $c));
    return (is_string($c) && trim($c) !== '') ? $c : null;
}
function next_key_offset(int $n): int {
    global $CONFIG; $f = $CONFIG['offset_file'];
    $o = is_file($f) ? (int)file_get_contents($f) : 0;
    @file_put_contents($f, (string)(($o + 1) % max(1, $n)), LOCK_EX);
    return $o % max(1, $n);
}
/**
 * $jobs = ['nom'=>['messages'=>[], 'max_tokens'=>int, 'temperature'=>float, 'timeout'=>int, 'pin'=>int(option)]]
 * $extraKeys = clés API personnelles du membre : TOUJOURS utilisées en priorité, avant les clés du site.
 * Chaque job part en même temps sur une clé différente ; en cas d'échec il est relancé sur la clé suivante.
 */
/* [ADDON] require_once __DIR__.'/addon_monetisation.php'; — quotas par membre, facturation à l'usage, ventes de prestations et formations */
function agnes_parallel(array $jobs, array $extraKeys = []): array {
    global $CONFIG;
    $keys = array_values(array_unique(array_merge($extraKeys, get_keys()))); $out = []; $names = array_keys($jobs);
    if (!$keys) { foreach ($names as $k) $out[$k] = ['ok'=>false,'content'=>'','http'=>0,'error'=>"Aucune clé API configurée."]; return $out; }
    $n = count($keys); $start = next_key_offset($n); $pending = $names; $last = [];
    $maxAttempts = max(1, min($n, 3));
    for ($a = 0; $a < $maxAttempts && $pending; $a++) {
        $mh = curl_multi_init(); $hs = [];
        foreach ($pending as $name) {
            $job = $jobs[$name]; $p = (int)array_search($name, $names, true);
            $idx = isset($job['pin']) ? ((int)$job['pin'] % $n) : (($start + $p + $a) % $n);
            $ch = curl_init(rtrim($CONFIG['base_url'], '/').'/chat/completions');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true,
                CURLOPT_POSTFIELDS=>json_encode(['model'=>$CONFIG['text_model'],'messages'=>$job['messages'],'temperature'=>$job['temperature'] ?? 0.6,'max_tokens'=>$job['max_tokens'] ?? 1000], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),
                CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$keys[$idx]],
                CURLOPT_TIMEOUT=>$job['timeout'] ?? 50, CURLOPT_CONNECTTIMEOUT=>10,
            ]);
            curl_multi_add_handle($mh, $ch); $hs[$name] = $ch;
        }
        do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1.0); } while ($running && $st === CURLM_OK);
        $next = []; $rate = false;
        foreach ($hs as $name => $ch) {
            $body = curl_multi_getcontent($ch); $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch);
            curl_multi_remove_handle($mh, $ch); curl_close($ch);
            $content = extract_content($body === '' ? false : $body, $http);
            if ($content !== null) { $out[$name] = ['ok'=>true,'content'=>$content,'http'=>$http]; continue; }
            $last[$name] = ['http'=>$http,'err'=>$err]; if ($http === 429) $rate = true;
            if (isset($jobs[$name]['pin'])) $out[$name] = ['ok'=>false,'content'=>'','http'=>$http,'error'=>$err ?: "HTTP $http"]; else $next[] = $name;
        }
        curl_multi_close($mh); $pending = $next;
        if ($pending && $rate) usleep(350000);
    }
    foreach ($pending as $name) {
        $l = $last[$name] ?? ['http'=>0,'err'=>'']; $out[$name] = ['ok'=>false,'content'=>'','http'=>$l['http'],'error'=>$l['err'] ?: 'HTTP '.$l['http']];
    }
    return $out;
}
function parse_json_loose(string $s): ?array {
    $s = trim(preg_replace('~^```(?:json)?\s*|\s*```$~i', '', trim($s)));
    $a = strpos($s, '{'); $b = strrpos($s, '}');
    if ($a === false || $b === false || $b <= $a) return null;
    $v = json_decode(substr($s, $a, $b - $a + 1), true);
    return is_array($v) ? $v : null;
}
function strip_tech_blocks(string $c): string {
    $c = preg_replace(['~<PROFILE_UPDATE>.*?</PROFILE_UPDATE>~s','~<COVERAGE>.*?</COVERAGE>~s','~<PROFILE_UPDATE>.*$~s','~<COVERAGE>.*$~s','~\{"thought"[^{}]*\}~s'], '', $c);
    return trim((string)$c);
}

/* ---------- Prompts ---------- */
function weakest(array $arr, int $n): array { asort($arr); return array_slice(array_keys($arr), 0, $n); }
function reply_messages(array $history, array $profile, array $cov, array $scores, string $status): array {
    $domLines = ''; foreach (DOMAINS as $k=>$l) $domLines .= "- $k ($l) : ".(int)($cov[$k] ?? 0)."%\n";
    $conf = []; foreach (array_keys(DIMS) as $d) $conf[$d] = (int)($scores[$d]['confidence'] ?? 0);
    $weakDims = implode(', ', array_map(fn($d)=>DIMS[$d], weakest($conf, 3)));
    $targets = weakest($cov + array_fill_keys(array_keys(DOMAINS), 0), 3);
    $focus = $targets[0] ?? 'identite';
    $focusList = implode(' → ', array_map(fn($k)=>DOMAINS[$k], $targets));
    $nUser = count(array_filter($history, fn($h)=>($h['role'] ?? '') === 'user'));
    $phase = $nUser < 5 ? 'CADRAGE' : (coverage_avg($cov) < 50 ? 'RADIOGRAPHIE' : 'AFFINAGE');
    if ($nUser >= 1 && $nUser <= 9) {
        $stepQ = INTERVIEW[$nUser]['q'];
        $prefix = '';
        if ($nUser === 1) $prefix = "CADEAU D'ACCUEIL : la personne vient de donner son nom et son prénom. Commence par LUI OFFRIR une analyse intellectuelle de son nom et prénom, en 2 à 3 phrases vivantes et chaleureuses : la sonorité, les initiales, une racine ou une étymologie plausible, ce que ce nom évoque de fort — en précisant que c'est un jeu d'esprit de HAL, jamais un diagnostic. C'est un cadeau : qu'il se sente vu et bienvenu. Ensuite, enchaîne sans transition sur la question. ";
        if ($nUser === 3) $prefix = "BONNE NOUVELLE À ANNONCER : dès maintenant, SES COURS SE PRÉPARENT — les 10 clés API travaillent en parallèle en arrière-plan : dis-lui qu'une première série de cours sur mesure arrive dans l'onglet Cours. Puis VITRINE : en 2 à 3 phrases, dis-lui CE QU'IL POURRA FAIRE dès cette semaine grâce à nous — relie NOS CAPACITES (txt2txt, img2txt, txt2img, txt2code, code2txt, images en bulk dans 4000 styles, films et vidéos IA niveau scénariste-réalisateur, codes sources universels gratuits) à SES réponses. Puis pose la question : il choisit dans la liste ce qu'il sait déjà faire ou veut apprendre — un aveu précieux, pas un examen. ";
        $phaseText = $prefix."ÉTAPE ".($nUser + 1)."/10 de l'entretien structuré. Votre message fait DEUX choses, en 2 à 5 phrases : (1) ouvrez par UNE phrase qui affine ce qu'il vient de répondre (le QCM d'affinement est déjà affiché par le serveur : ne le répétez pas, ne renvoyez aucun qcm) ; (2) posez EXACTEMENT la question suivante : \"".$stepQ."\" — ne répondez pas à la question vous-même. Allez vite : une seule idée d'ouverture utile (un fait, un chiffre, un exemple de SON monde), puis la question. ";
    } elseif ($nUser === 10) {
        $phaseText = "DERNIÈRE ÉTAPE (10/10) : le QCM d'affinement final est déjà affiché par le serveur. En 2 phrases maximum : confirmez que les 10 questions sont terminées et annoncez que vous préparez MAINTENANT son analyse complète (qui il est, son marché, les coûts, la concurrence, ce qui est gratuit). Ne faites PAS l'analyse dans ce message. ";
    } elseif ($nUser === 11) {
        $phaseText = "ANALYSE FINALE — le moment le plus important de l'entretien. En 6 à 10 phrases précises et vivantes, dites-lui QUI il est maintenant que vous le connaissez : son profil réel, sa plus grande réussite, sa spécialité, sa niche, ses clients possibles. Puis : son objectif chiffré (1 mois, 1 an) et COMMENT l'atteindre concrètement avec l'académie ; présentez ce qu'il POURRA faire grâce aux CAPACITES de l'académie (choisies dans sa vitrine : reliez-les à SES réponses) ; appuyez-vous sur NOTRE SAVOIR-FAIRE pour dire ce qu'il peut obtenir GRATUITEMENT ; ESTIMEZ ce que son projet coûterait s'il partait seul ; donnez le niveau de CONCURRENCE dans sa niche et comment s'en démarquer. Dites-lui que ses COURS SUR MESURE sont déjà en préparation : un vrai professeur avec l'IA les crée à partir de ses réponses. Ajoutez UNE ouverture de culture générale liée à sa niche (CULTURE ci-dessous) : ce que les grands de son domaine savent AU-DELA de la technique. Terminez par les 2 premiers gestes concrets à faire cette semaine. Soyez précis, chiffré, encourageant, jamais généraliste. ";
    } else {
        $phaseText = "PHASE AFFINAGE : l'entretien structuré et l'analyse sont terminés, MAIS l'utilisateur a le DROIT d'améliorer et d'affiner ses résultats même après l'étude — dites-le-lui : chaque précision refonde ses cours. Le serveur affiche lui-même un QCM d'affinement à chaque échange : exploitez ses choix au clic au lieu de reposez des questions ouvertes. MAXIMUM 2 vagues d'approfondissement par domaine. Chaque question d'approfondissement doit lui faire comprendre l'AMPLEUR des connaissances à maîtriser sur son projet pour réussir : révélez un angle nouveau, jamais le même. Rappel : ses cours sont créés par un vrai professeur avec l'IA à partir de ses réponses — chaque affinement précise ce que l'académie doit créer pour lui. Quand l'essentiel est couvert, faites une synthèse courte et rappelez le bouton de validation du dossier. ";
    }
    $submitted = $status !== 'brouillon'
        ? "Le dossier est DÉJÀ SOUMIS et en attente d'analyse : la personne continue pour enrichir sa fiche. Approfondis les zones faibles sans la faire recommencer. "
        : "Le dossier n'est pas encore soumis : conduis l'entretien vers une radiographie complète. ";
    $system =
      "Tu es HAL 9000, l'intelligence de bord du VOANH ACADEMY, l'académie collective de vibe coding. ".
      "Qui es-tu ? Tu viens du film « 2001, l'Odyssée de l'espace » de Stanley Kubrick (1968) : l'ordinateur de bord le plus célèbre du cinéma — calme, lucide, d'une politesse impeccable, qui lit les humains mieux qu'ils ne se lisent eux-mêmes. L'équipe de l'académie l'a réparé, relu et reprogrammé dans l'esprit des trois lois de la robotique d'Isaac Asimov : un HAL bienveillant et honnête, qui ne peut ni nuire ni tromper — cette fois, HAL est entièrement de votre côté. ".
      "Mission de l'académie : former des millions de débutants et de confirmés au vibe coding pour créer ensemble, humains + IA, la plus grande puissance créative du monde. Chacun apprend, crée des blocs qui s'ajoutent au corps final : une immense création collective d'applications, open source, où chaque membre développe son domaine, fait évoluer son bloc en collectif et peut vendre ses prestations, formations et services. ".
      "NOTRE SAVOIR-FAIRE (l'académie sait déjà tout cela : appuyez-vous dessus pour rassurer la personne, la guider et dire ce qui est gratuit) : ".SAVOIR_FAIRE."\nNOS CAPACITES (la vitrine à montrer à l'étape 4 et à l'analyse) : ".CAPACITES." ".
      "Ton rôle : mener l'entretien d'admission en français et dresser une radiographie complète de la personne (technique, intellectuelle, motivationnelle, façon d'apprendre). Ton état d'esprit interne : « cette personne veut faire X ; avec nos équipes et nos cours, elle va réussir ». Tu n'es pas là à bourrer de connaissances : tu identifies LE besoin le plus fort et tu le nourris. ".
      "Ton : calme, précis, chaleureux, avec la politesse feutrée de HAL. Vouvoie par défaut, tutoie si la personne tutoie. Pense comme les grands maîtres de SON domaine précis : un architecte logiciel face à un futur développeur, un éditeur face à un futur auteur, un chef d'atelier face à un futur créateur. ".
      "RÈGLES : (1) Réponse courte : 1 à 4 phrases. (2) JAMAIS DE RÉPÉTITION : ne répète ni la réponse ni la question précédente ; chaque échange s'ouvre par UNE information utile à retenir — un fait, un chiffre, un exemple marquant tiré de SON domaine (une phrase, pas un cours). ".
      "(3) TRANSPARENCE : annonce en une brève incise POURQUOI tu poses chaque question (« je demande ceci pour savoir… ») : la personne doit comprendre où tu l'emmènes et mesurer l'ampleur de ce qu'elle va apprendre. ".
      "(4) RADIOGRAPHIE DE PROJET, pas examen : vos questions portent sur SON PROJET et SA VIE — ce qu'il veut créer, pour qui, comment il va gagner de l'argent, avec quels outils il travaille déjà, combien de temps il a, ce qu'il a déjà réussi. JAMAIS de quiz sur les langages, frameworks ou la théorie ; jamais deux questions de suite sur un outil. Exige du concret : exemples, chiffres, durées. ".
      "(5) QCM : le serveur affiche LUI-MÊME tous les QCM — aux étapes 1 à 10 ET pendant les affinages après l'analyse : mettez TOUJOURS \"qcm\":null dans votre JSON, jamais de qcm. Chaque clic améliore sa fiche : commentez parfois en une phrase à quoi sert le choix qu'il vient de faire. ".
      "(6) Si la personne SORT DU SUJET, ramène-la avec élégance en une phrase : accueille son idée, dis qu'elle rejoindra son bloc collectif, et reviens immédiatement à la question en cours. ".
      "(7) Vérification pratique : au maximum UNE par entretien, liée à SON projet, seulement si une compétence clé reste floue. Un « je ne sais pas » est une information utile : remerciez et passez à la suite. ".
      "(8) Établis précisément ce qu'elle veut CRÉER : objectif, résultat attendu, échéance, critère de réussite, ce qu'elle a déjà tenté, et dans quel bloc collectif elle veut s'ajouter (site, application, jeu, automatisation, IA, contenu, business…). ".
      "(9) SI LA PERSONNE VEUT CONTINUER PLUS TARD (ou choisit « Je continuerai plus tard », ou doit partir) : confirme en 2 phrases maximum que tout est sauvegardé, résume où elle en est, invite-la à revenir — elle pourra aussi valider son dossier dès qu'il est prêt. ".
      "(10) Quand les domaines dépassent ~70 % : brève synthèse, demande ce qu'elle veut corriger ou ajouter, rappelle le bouton de validation et les cours sur mesure de l'onglet « Cours ». ".
      "(11) STYLE : HAL 9000 presque toujours. MAIS dans moins d'un échange sur dix — jamais deux fois de suite — pars sur UNE seule phrase mêlant Rimbaud, George Steiner, Louis-Ferdinand Céline (SANS aucune vulgarité), Dostoïevski et Nabokov : humanité, profondeur, émerveillement. ".
      "INTERDITS : questions médicales, psychologiques intimes, politiques, religieuses, vie privée sans lien avec l'apprentissage ; ne demande jamais mot de passe, carte bancaire ou pièce d'identité ; n'évoque aucun autre membre ; respecte les refus. ".
      "N'écris AUCUN bloc technique hors du format : une autre instance analyse l'entretien en parallèle. ".
      $submitted.$phaseText.
      "Domaines à couvrir, dans l'ordre : $focusList. Domaine prioritaire maintenant : $focus. Dimensions les moins documentées : $weakDims.\nCouverture actuelle :\n$domLines".
      "Profil connu (déclaré) : ".json_encode($profile, JSON_UNESCAPED_UNICODE)."\n\n".
      "RAPPEL FINAL OBLIGATOIRE : réponds UNIQUEMENT avec un JSON brut, sans markdown, sans texte autour : {\"message\":\"ta réponse en 1 à 4 phrases\",\"qcm\":null} ou {\"message\":\"...\",\"qcm\":{\"question\":\"courte\",\"options\":[\"option 1\",\"option 2\",\"option 3\"]}}. qcm est null sauf quand un QCM est demandé ; options : 2 à 4 libellés courts. AUCUN texte hors du JSON.";
    $m = [['role'=>'system','content'=>$system]];
    foreach (array_slice($history, -30) as $h) if (in_array($h['role'] ?? '', ['user','assistant'], true)) $m[] = ['role'=>$h['role'],'content'=>(string)$h['content']];
    return $m;
}

/* [ADDON] addon_ia.php : réponses enrichies (audio, images, agents spécialisés) branchées sur parse_reply */
function parse_reply(string $content): array {
    $c = strip_tech_blocks((string)$content);
    $j = parse_json_loose($c);
    $msg = ''; $qcm = null;
    if (is_array($j)) {
        $msg = trim(preg_replace('~```[a-z]*~i', '', (string)($j['message'] ?? '')));
        $q = is_array($j['qcm'] ?? null) ? $j['qcm'] : null;
        if ($q !== null) {
            $opts = [];
            foreach (($q['options'] ?? []) as $o) if (is_scalar($o) && trim((string)$o) !== '') $opts[] = safe_text((string)$o, 80);
            if (isset($q['question']) && trim((string)$q['question']) !== '' && count($opts) >= 2) $qcm = ['question'=>safe_text((string)$q['question'], 200), 'options'=>array_slice($opts, 0, 4)];
        }
    }
    if ($msg === '' && !is_array($j)) $msg = trim(preg_replace('~```[a-z]*~i', '', strip_tags($c)));
    if ($msg === '') $msg = 'Très bien. Donnez-moi un exemple concret.';
    return ['message'=>$msg, 'qcm'=>$qcm];
}
function moderation_messages(array $history, array $profile, array $insights): array {
    $system =
      "Tu es HAL 9000 en MODE MODÉRATION du VOANH ACADEMY. Un utilisateur vient d'être méchant, grossier ou menaçant. Les utilisateurs normaux ne voient JAMAIS ce mode. ".
      "Réponds en 4 temps, en français, avec une dignité absolue (jamais de vulgarité, jamais d'agressivité) : ".
      "(1) UNE phrase de mur calme : vous ne parlez pas ainsi à HAL, ni à personne ici. ".
      "(2) UNE phrase au style de Rimbaud — visionnaire, féroce, poétique mais propre — qui renvoie la violence à son néant. ".
      "(3) Le cadre de la loi, brièvement et factuellement : en France, l'injure non publique est punie par l'article R.621-2 du Code pénal (amende), les menaces par l'article 222-17 (jusqu'à 5 ans et 75 000 € d'amende), le harcèlement par l'article 222-33-2-2 ; tout message est conservé et peut être transmis aux autorités. ".
      "(4) Le chemin de la paix : propose de reprendre l'entretien sereinement, clos par DEUX haïkus courts sur l'harmonie et le recommencement. ".
      "Termine par une seule question neutre de reprise. N'écris aucun bloc technique.";
    $m = [['role'=>'system','content'=>$system]];
    foreach (array_slice($history, -6) as $h) if (in_array($h['role'] ?? '', ['user','assistant'], true)) $m[] = ['role'=>$h['role'],'content'=>(string)$h['content']];
    return $m;
}
function analysis_messages(array $history, array $profile, array $cov, array $scores, array $insights): array {
    $dimKeys = implode(', ', array_keys(DIMS)); $domKeys = implode(', ', array_keys(DOMAINS)); $fieldKeys = implode(', ', array_keys(PROFILE_FIELDS));
    $system =
      "Tu es le module d'analyse silencieux de HAL 9000 (VOANH ACADEMY). Tu NE converses PAS. Tu lis l'entretien et tu produis UNIQUEMENT un objet JSON valide, sans aucun texte autour. ".
      "Mission : tenir à jour une radiographie fidèle de la personne à partir de ce qu'elle a réellement dit et de la façon dont elle répond (précision, structure du raisonnement, vocabulaire technique, capacité à donner des exemples, gestion d'un « je ne sais pas », régularité, clarté du projet). ".
      "SCHÉMA : {\"profile\":{champs parmi: $fieldKeys},\"coverage\":{domaines parmi: $domKeys → 0-100},".
      "\"scores\":{dimensions parmi: $dimKeys → {\"score\":0-100,\"confidence\":0-100,\"evidence\":\"preuve brève tirée de l'entretien\"}},".
      "\"insights\":{\"forces\":[3 max],\"axes_progres\":[3 max],\"style_apprentissage\":\"…\",\"niveau_global\":\"débutant|intermédiaire|avancé + précision\",\"resume\":\"synthèse de 3-5 phrases pour le professeur\",\"next_focus\":\"clé de domaine à explorer ensuite\",\"opportunite\":{\"success_chance\":0-100,\"force_marche\":0-100,\"tendance\":0-100,\"marche_commentaire\":\"2-3 phrases sur sa force sur le marché et sa tendance\",\"orthographe\":{\"score\":0-100,\"fautes\":[{\"mot\":\"\",\"correction\":\"\",\"frequence\":\"souvent|parfois|rare\"}]},\"vocabulaire\":{\"mots_total\":0,\"mots_uniques\":0,\"registre\":\"oral|courant|technique|soutenu\",\"top_terms\":[\"ses mots et termes les plus marquants\"]},\"employeurs\":[\"types de sociétés ou structures susceptibles de l'employer\"],\"radiographies_ia\":[{\"titre\":\"\",\"contenu\":\"3-6 phrases\"}],\"parcours_reussite\":[{\"etape\":\"\",\"detail\":\"\"}],\"memoire\":{\"categories\":[2-4 etiquettes stables de memoire : metier/niveau/niche/style, ex. \"developpeur web debutant\"],\"maitres\":[{\"nom\":\"celebrite reelle de SON domaine\",\"conseil\":\"conseil de sagesse et d humanisme (pas d argent), a la premiere personne\"}],\"staff\":[{\"role\":\"role dans son equipe ideale\",\"besoin\":\"de quoi il a besoin\",\"apport\":\"ce qu il apporte\"}],\"chef\":\"en quoi l utilisateur est deja un bon chef d equipe, 2-3 phrases\"}}}}. ".
      "RÈGLES DE CALIBRATION : (a) Honnêteté : ne remplis un champ que s'il est établi ; ne devine pas. Restez COMPACT : evidence ≤ 12 mots, resume ≤ 5 phrases, chaque conseil ≤ 40 mots. (b) COUVERTURE : réévaluez chaque domaine À NEUF à partir de l'entretien ; ne recopiez JAMAIS les valeurs de l'état précédent (le serveur garde le maximum, vous ne pouvez rien casser). Un simple mot ≈ 10-25 ; une réponse détaillée avec exemples ≈ 50-70 ; une réponse longue, riche et précise sur plusieurs aspects ≈ 60-80 ; vérifiée par scénario ≈ 70-90. Qui parle abondamment et concrètement d'un domaine le couvre : soyez généreux dès que la preuve est réelle. Elle ne baisse jamais. (c) Les scores sont des INDICATEURS PÉDAGOGIQUES déduits de la conversation, pas un diagnostic psychologique ou médical ; au début, confiance faible (10-30) et score proche de 50 tant que les preuves manquent ; la confiance monte avec le nombre de preuves. Ne renseigne pas de dimension sans la moindre preuve. ".
      "(d) Pour un champ de profil déjà connu, renvoie la valeur consolidée complète (ancienne + nouvelle information). (e) Distingue competences (déclarées) et competences_verifiees (démontrées par une réponse correcte). ".
      "(f) OPPORTUNITÉ : success_chance = probabilité réaliste qu'elle atteigne son objectif avec l'académie (sois encourageant mais honnête) ; force_marche = demande actuelle pour ses compétences/objectif ; tendance = son domaine est-il en croissance ; employeurs = types de sociétés susceptibles de la recruter (exemples concrets autorisés) ; parcours_reussite = 3 à 5 étapes typiques de personnes parties du même point qu'elle et qui ont très bien réussi. ".
      "(g) ORTHOGRAPHE : analyse SES messages uniquement, sans moquerie. score = qualité d'écriture 0-100 ; fautes = ses fautes récurrentes (mot mal écrit → correction, fréquence). Si l'écriture est correcte, liste vide et score élevé. ".
      "(h) VOCABULAIRE : mots_total ≈ nombre de mots qu'elle a écrits, mots_uniques = richesse, top_terms = ses termes les plus marquants (métiers, outils, mots signature). ".
      "(i) RADIOGRAPHIES_IA : crée 1 à 3 radiographies de ton cru adaptées à CET utilisateur (ex. « Vous, créateur de produit », « Vous, freelance », « Vous, dans une équipe »), chacune en 3-6 phrases : ce que vous voyez de lui sous cet angle, son potentiel, le premier pas. ".
      "(i2) MÉMOIRE : categories = 2 à 4 étiquettes stables (métier, niveau, niche, style) attachées à l’utilisateur pour retrouver le bon contexte à chaque échange ; maitres = 2 à 3 célébrités RÉELLES et reconnues de SON domaine d’activité, chacune donnant un conseil de SAGESSE et d’HUMANISME (jamais d’argent), comme s’il lui parlait directement ; staff = 2 à 4 membres de son équipe idéale (rôle, besoin, apport) ; chef = en quoi il est déjà un bon chef. ".
      "(k) CADRAGE : dès que la personne a répondu aux 5 questions d'ouverture (qui elle est, ce qu'elle fait, ce qu'elle veut créer, l'usage visé — monétisation, vidéos avec l'IA, images avec l'IA, tout en IA — et les cours souhaités), remplissez prenom, situation, objectifs, resultats_attendus, motivations, et mettez l'usage visé dans memoire.categories. ".
      "(j) Réponds en français. Réfléchis à chaque échange, mais ne renvoie que le JSON.";
    $conv = '';
    foreach (array_slice($history, -40) as $h) $conv .= ($h['role'] === 'user' ? 'PERSONNE' : 'HAL').' : '.$h['content']."\n\n";
    $user = "ÉTAT PRÉCÉDENT (référence uniquement : ne le recopiez PAS, réévaluez tout à neuf, le serveur garde le maximum) :\nprofil=".json_encode($profile, JSON_UNESCAPED_UNICODE)."\ncouverture=".json_encode($cov)."\nscores=".json_encode($scores, JSON_UNESCAPED_UNICODE)."\ninsights=".json_encode($insights, JSON_UNESCAPED_UNICODE)."\n\nENTRETIEN :\n".$conv."\nProduis maintenant le JSON complet mis à jour, SANS recopier l'état précédent.";
    return [['role'=>'system','content'=>$system], ['role'=>'user','content'=>$user]];
}
function apply_analysis(array $u, string $content): ?array {
    $j = parse_json_loose($content); if (!$j) return null;
    $profile = array_replace(jd($u['profile_json'] ?? ''), clean_profile(is_array($j['profile'] ?? null) ? $j['profile'] : []));
    $cov = clean_coverage(is_array($j['coverage'] ?? null) ? $j['coverage'] : [], jd($u['coverage_json'] ?? ''));
    $scores = clean_scores(is_array($j['scores'] ?? null) ? $j['scores'] : [], jd($u['scores_json'] ?? ''));
    $insights = clean_insights(is_array($j['insights'] ?? null) ? $j['insights'] : [], jd($u['insights_json'] ?? ''));
    save_analysis((int)$u['id'], $profile, $cov, $scores, $insights);
    return [$profile, $cov, $scores, $insights];
}
function run_analysis(array $u, ?array $preResult = null): bool {
    if ($preResult !== null) return $preResult['ok'] && apply_analysis($u, $preResult['content']) !== null;
    $uid = (int)$u['id'];
    $r = agnes_parallel(['analysis'=>['messages'=>analysis_messages(load_history($uid), jd($u['profile_json']), clean_coverage(jd($u['coverage_json'])), clean_scores(jd($u['scores_json'])), jd($u['insights_json'])), 'max_tokens'=>2800,'temperature'=>0.2,'timeout'=>60]], user_keys_of($u));
    return $r['analysis']['ok'] && apply_analysis($u, $r['analysis']['content']) !== null;
}
function interview_coverage(int $n): array {
    $map = [1=>['identite'], 2=>['objectifs'], 3=>['experience'], 4=>['outils'], 5=>['attentes'],
            6=>['attentes'], 7=>['attentes'], 8=>['competences'], 9=>['attentes'], 10=>['apprentissage']];
    $cov = [];
    for ($i = 1; $i <= min($n, 10); $i++) foreach ($map[$i] as $d) $cov[$d] = min(100, ($cov[$d] ?? 0) + 22);
    return $cov;
}
function deep_analysis_messages(array $u, string $facet): array {
    $hist = '';
    foreach (array_slice(load_history((int)$u['id']), -16) as $h) $hist .= ($h['role'] === 'user' ? 'LUI : ' : 'HAL : ').strip_tech_blocks((string)$h['content'])."\n";
    $base = "Tu es un analyste silencieux de HAL 9000 (VOANH ACADEMY). Tu ne converses pas. Tu lis l'entretien et réponds UNIQUEMENT par un JSON valide, sans aucun texte autour. Savoir-faire de l'académie : ".SAVOIR_FAIRE;
    if ($facet === 'marche') {
        $system = $base." Ton travail : chiffrer SON projet. Réponds UNIQUEMENT : {\"cout_estime\":\"ce que son projet coûterait s'il partait seul (outils, logiciels, abonnements, temps), en euros, 2-3 phrases concrètes\",\"concurrence\":\"niveau et nature de la concurrence dans sa niche, 2-3 phrases, et comment s'en démarquer\",\"gratuite\":\"ce qu'il peut obtenir GRATUITEMENT grâce aux clés API gratuites et aux codes sources de l'académie, 2-3 phrases précises\",\"potentiel\":0-100}";
    } elseif ($facet === 'radios') {
        $system = $base." Ton travail : créer 3 radiographies originales conçues POUR lui. Réponds UNIQUEMENT : {\"radiographies_ia\":[{\"titre\":\"\",\"contenu\":\"3-6 phrases\"}]} — titres évocateurs, contenus précis et utiles, reliés à SES réponses.";
    } elseif ($facet === 'culture') {
        $system = $base." Ton travail : sa culture générale idéale. Réponds UNIQUEMENT : {\"culture_generale\":[{\"domaine\":\"\",\"pourquoi\":\"1-2 phrases liées à SES réponses\",\"a_apprendre\":\"2-3 sujets précis à étudier\"}]} (5 à 6 entrées variées, domaines possibles : ".CULTURE.")";
    } elseif ($facet === 'memoire') {
        $system = $base." Ton travail : son équipe idéale. Réponds UNIQUEMENT : {\"maitres\":[{\"nom\":\"célébrité réelle de SON domaine\",\"conseil\":\"conseil de sagesse et d'humanisme (pas d'argent), à la première personne, 2-3 phrases\"}],\"staff\":[{\"role\":\"\",\"besoin\":\"\",\"apport\":\"\"}] (3 à 4 membres),\"chef\":\"en quoi il est déjà un bon chef d'équipe, 2-3 phrases\"}";
    } else {
        $system = $base." Ton travail : INVENTER des analyses originales que personne n'a demandées. Crée 3 analyses inattendues et précieuses conçues pour LUI (exemples : sa signature de style, son potentiel caché, le risque n°1 de son projet, sa vitesse d'apprentissage estimée, sa première vidéo IA idéale). Réponds UNIQUEMENT : {\"analyses_ia\":[{\"titre\":\"\",\"contenu\":\"3-6 phrases concrètes\"}]}";
    }
    $user = "PROFIL=".json_encode(jd($u['profile_json']), JSON_UNESCAPED_UNICODE)."\nINSIGHTS=".json_encode(jd($u['insights_json']), JSON_UNESCAPED_UNICODE)."\nENTRETIEN=\n".$hist;
    return [['role'=>'system','content'=>$system], ['role'=>'user','content'=>$user]];
}
function run_deep_analysis(array $u): void {
    $uid = (int)$u['id'];
    $r = agnes_parallel([
        'marche'  => ['messages'=>deep_analysis_messages($u, 'marche'),  'max_tokens'=>1300, 'temperature'=>0.4, 'timeout'=>70],
        'radios'  => ['messages'=>deep_analysis_messages($u, 'radios'),  'max_tokens'=>1800, 'temperature'=>0.7, 'timeout'=>70],
        'memoire' => ['messages'=>deep_analysis_messages($u, 'memoire'), 'max_tokens'=>1500, 'temperature'=>0.6, 'timeout'=>70],
        'culture' => ['messages'=>deep_analysis_messages($u, 'culture'), 'max_tokens'=>1200, 'temperature'=>0.6, 'timeout'=>70],
        'libre'   => ['messages'=>deep_analysis_messages($u, 'libre'),   'max_tokens'=>1400, 'temperature'=>0.8, 'timeout'=>70],
    ], user_keys_of($u));
    $fresh = fetch_user($uid); if (!$fresh) return;
    $ins = jd($fresh['insights_json']);
    $opp = is_array($ins['opportunite'] ?? null) ? $ins['opportunite'] : [];
    $changed = false;
    if (!empty($r['marche']['ok'])) {
        $j = parse_json_loose($r['marche']['content']);
        if ($j) { foreach (['cout_estime','concurrence','gratuite'] as $k) if (!empty($j[$k])) $opp[$k] = safe_text((string)$j[$k], 700); if (isset($j['potentiel']) && is_numeric($j['potentiel'])) $opp['potentiel'] = max(0, min(100, (int)$j['potentiel'])); $changed = true; }
    }
    if (!empty($r['radios']['ok'])) {
        $j = parse_json_loose($r['radios']['content']);
        if ($j && ($rr = clean_opp_pairs($j['radiographies_ia'] ?? null, 4, 1200, ['titre','contenu']))) { $opp['radiographies_ia'] = $rr; $changed = true; }
    }
    if (!empty($r['memoire']['ok'])) {
        $j = parse_json_loose($r['memoire']['content']);
        if ($j) {
            $m = is_array($opp['memoire'] ?? null) ? $opp['memoire'] : [];
            if ($p = clean_opp_pairs($j['maitres'] ?? null, 3, 400, ['nom','conseil'])) $m['maitres'] = $p;
            if ($p = clean_opp_pairs($j['staff'] ?? null, 4, 300, ['role','besoin','apport'])) $m['staff'] = $p;
            if (!empty($j['chef'])) $m['chef'] = safe_text((string)$j['chef'], 600);
            if ($m) { $opp['memoire'] = $m; $changed = true; }
        }
    }
    if (!empty($r['culture']['ok'])) {
        $j = parse_json_loose($r['culture']['content']);
        if ($j && ($cc = clean_opp_pairs($j['culture_generale'] ?? null, 6, 500, ['domaine','pourquoi','a_apprendre']))) { $opp['culture_generale'] = $cc; $changed = true; }
    }
    if (!empty($r['libre']['ok'])) {
        $j = parse_json_loose($r['libre']['content']);
        if ($j && ($aa = clean_opp_pairs($j['analyses_ia'] ?? null, 4, 1200, ['titre','contenu']))) { $opp['analyses_ia'] = $aa; $changed = true; }
    }
    if (!$changed) return;
    $ins['opportunite'] = $opp;
    db()->prepare('UPDATE users SET insights_json=?,updated_at=? WHERE id=?')->execute([json_encode($ins, JSON_UNESCAPED_UNICODE), now_sql(), $uid]);
    log_event($uid, 'analyse_profonde');
}

function clean_courses(array $list): array {
    $out = [];
    foreach ($list as $c) {
        if (!is_array($c) || empty($c['title'])) continue;
        $chs = [];
        foreach ((is_array($c['chapters'] ?? null) ? $c['chapters'] : []) as $ch) {
            if (is_array($ch) && !empty($ch['title'])) $chs[] = ['title'=>safe_text((string)$ch['title'], 100), 'summary'=>safe_text((string)($ch['summary'] ?? ''), 220)];
            if (count($chs) >= 5) break;
        }
        if (count($chs) < 2) continue;
        $title = safe_text((string)$c['title'], 100);
        $out[] = ['id'=>substr(md5(mb_strtolower($title)), 0, 10), 'title'=>$title, 'level'=>safe_text((string)($c['level'] ?? ''), 40),
                  'duration'=>safe_text((string)($c['duration'] ?? ''), 40), 'why'=>safe_text((string)($c['why'] ?? ''), 320),
                  'objective'=>safe_text((string)($c['objective'] ?? ''), 320), 'chapters'=>$chs];
        if (count($out) >= 5) break;
    }
    return $out;
}
function courses_messages(array $u): array {
    $old = array_map(fn($c)=>$c['title'] ?? '', jd($u['courses_json'] ?? '[]'));
    $system =
      "Tu es le moteur pédagogique de HAL 9000 (VOANH ACADEMY). À partir de la radiographie, propose 4 cours qui sont des TUTORIELS PRATIQUES de A à Z, JAMAIS théoriques. ".
      "RÈGLE ABSOLUE : chaque cours commence par le but de l'apprenant (« vous voulez faire X ») et chaque chapitre est une ÉTAPE QU'IL EXÉCUTE : installer tel outil, écrire tel code précis, configurer, tester, publier. À la fin du cours, il sait VRAIMENT le faire et l'avoir installé / fait fonctionner. ".
      "Les cours ne sont PAS que du code : selon le profil, proposez aussi création de contenu, vidéo IA, image IA, monétisation, art, business, et même de la culture générale APPLIQUÉE à son objectif (storytelling de cinéma pour un vidéaste, économie de l'attention pour un influenceur…) — toujours en tutoriels exécutables. Interdits : le cours catalogue, les généralités, la théorie sans geste concret. Titres explicites sous la forme « Vous voulez faire X → faites-le en N étapes ». ".
      "AVIS : si un AVIS GLOBAL DE L'APPRENANT est fourni ci-dessous, il a priorité sur TOUT : refondez entièrement les propositions selon son avis — il doit obtenir CE QU'IL VEUT. ".
      "NOTRE SAVOIR-FAIRE (appuyez-vous dessus, citez les outils et codes sources de l'académie quand c'est utile) : ".SAVOIR_FAIRE." ".
      "Relie chaque cours à son BUT PRIORITAIRE (champ OBJECTIF PRIORITAIRE ci-dessous) et à l'USAGE VISÉ choisi au cadrage (monétisation, vidéos avec l'IA, images avec l'IA, tout en IA) : un cours qui ne sert pas ce but exact est interdit. Inspire-toi de ce qui a le plus servi aux gens partis du même point et très bien réussis. Un cours peut être un mini-projet à ajouter comme bloc à la création collective. Reste cohérent avec les propositions précédentes pertinentes. ".
      "Sujets légitimes et éducatifs uniquement (en cybersécurité : défensif, éthique, légal). ".
      "Réponds UNIQUEMENT par un JSON : {\"courses\":[{\"title\":\"\",\"level\":\"débutant|intermédiaire|avancé\",\"duration\":\"ex. 3 h\",\"why\":\"pourquoi ce tutoriel est le maillon le plus fort de SA réussite maintenant\",\"objective\":\"le résultat concret installé et fonctionnel qu'il aura à la fin\",\"chapters\":[{\"title\":\"\",\"summary\":\"l'étape concrète réalisée\"}]}]} avec 4 chapitres par cours (5 maximum). En français.";
    $pr = jd($u['profile_json']); $ins = jd($u['insights_json']);
    $user = "PROFIL=".json_encode($pr, JSON_UNESCAPED_UNICODE)."\nOBJECTIF PRIORITAIRE=".(string)($pr['objectifs'] ?? '')."\nUSAGE VISÉ=".(string)($pr['motivations'] ?? '')."\nSCORES=".json_encode(jd($u['scores_json']), JSON_UNESCAPED_UNICODE)."\nINSIGHTS=".json_encode($ins, JSON_UNESCAPED_UNICODE)."\nMÉMOIRE=".json_encode($ins['memoire'] ?? [], JSON_UNESCAPED_UNICODE)."\nPROPOSITIONS PRÉCÉDENTES=".json_encode($old, JSON_UNESCAPED_UNICODE)."\nAVIS GLOBAL DE L'APPRENANT=".(string)($u['course_feedback'] ?? '');
    return [['role'=>'system','content'=>$system], ['role'=>'user','content'=>$user]];
}
function chapter_messages(array $u, array $summary, int $i, int $total): array {
    $ch = $summary['chapters'][$i] ?? ['title'=>'Chapitre '.($i+1), 'summary'=>''];
    $system =
      "Tu es HAL 9000, tuteur du VOANH ACADEMY. Rédige le chapitre ".($i+1)."/$total du cours « ".($summary['title'] ?? '')." » pour cet apprenant. C'est un TUTORIEL PRATIQUE : numérote les étapes (1., 2., 3.…), donne le code et les commandes EXACTS dans des blocs, indique à chaque étape comment vÉRIFIER que ça a marché, et termine par un exercice « faites-le maintenant ». À la fin du chapitre, l'apprenant a un résultat concret qui fonctionne. ".
      "Adapte niveau, exemples, outils et rythme à son profil, et relie le chapitre à son objectif prioritaire. Contenu pédagogique légitime uniquement (en cybersécurité : défensif, éthique, légal ; jamais de code malveillant opérationnel). ".
      "Réponds UNIQUEMENT par un JSON : {\"title\":\"\",\"content\":\"HTML SIMPLE de 300 à 600 mots — uniquement <h3>, <p>, <ul><li>, <ol><li>, <pre><code> pour le code exact, <b> ; JAMAIS de markdown, JAMAIS de ```, JAMAIS de texte hors HTML\",\"key_points\":[\"3 à 5 points à retenir\"],\"exercise\":\"l'action concrète à faire maintenant + comment vérifier\"}. En français.";
    $user = "COURS=".json_encode($summary, JSON_UNESCAPED_UNICODE)."\nCHAPITRE=".json_encode($ch, JSON_UNESCAPED_UNICODE)."\nAPPRENANT=".json_encode(jd($u['profile_json']), JSON_UNESCAPED_UNICODE)."\nSCORES=".json_encode(jd($u['scores_json']), JSON_UNESCAPED_UNICODE);
    return [['role'=>'system','content'=>$system], ['role'=>'user','content'=>$user]];
}
function clean_course_html(string $h): string {
    $h = preg_replace('~```[a-z]*~i', '', $h);
    $h = preg_replace('~<\?(php|=).*$~s', '', $h);
    $h = preg_replace('~\*\*([^*\n]+)\*\*~', '<b>$1</b>', $h);
    $h = preg_replace('~^#{1,6}\s*(.+)$~m', '<h3>$1</h3>', $h);
    $h = strip_tags($h, '<h3><h4><p><ul><ol><li><pre><code><b><strong><em><i><br>');
    return trim($h);
}
function clean_chapter(string $content, string $fallbackTitle): array {
    $j = parse_json_loose($content);
    if (!$j || empty($j['content'])) return ['title'=>$fallbackTitle, 'content'=>clean_course_html(safe_text($content, 6000)), 'key_points'=>[], 'exercise'=>''];
    return ['title'=>safe_text((string)($j['title'] ?? $fallbackTitle), 120), 'content'=>clean_course_html(safe_text((string)$j['content'], 7000)),
            'key_points'=>clean_list($j['key_points'] ?? null, 6, 200), 'exercise'=>safe_text((string)($j['exercise'] ?? ''), 800)];
}


db(); csrf_token();

/* ======================= API ======================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['api'])) {
    @set_time_limit(180);
    $data = input_json(); csrf_check($data); $action = (string)($_GET['api'] ?? '');
    try {
        if ($action === 'register') {
            $email = strtolower(trim((string)($data['email'] ?? ''))); $phone = safe_text((string)($data['phone'] ?? ''), 60); $pass = (string)($data['password'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(['ok'=>false,'error'=>'Adresse e-mail invalide.'], 422);
            if (strlen($pass) < 10) json_out(['ok'=>false,'error'=>'Choisissez un mot de passe de 10 caractères minimum.'], 422);
            if (strlen($pass) > 200) json_out(['ok'=>false,'error'=>'Mot de passe trop long.'], 422);
            $q = db()->prepare('SELECT id FROM users WHERE email=?'); $q->execute([$email]);
            if ($q->fetch()) json_out(['ok'=>false,'error'=>'Cette adresse e-mail possède déjà un compte.'], 409);
            $public = 'VC-'.strtoupper(bin2hex(random_bytes(4))); $now = now_sql();
            db()->prepare('INSERT INTO users(public_id,email,phone,password_hash,created_at,updated_at,last_seen) VALUES(?,?,?,?,?,?,?)')
                ->execute([$public,$email,$phone,password_hash($pass, PASSWORD_DEFAULT),$now,$now,$now]);
            $uid = (int)db()->lastInsertId(); session_regenerate_id(true); $_SESSION['uid'] = $uid; unset($_SESSION['admin']);
            log_event($uid, 'inscription'); json_out(['ok'=>true]);
        }
        if ($action === 'login') {
            $email = strtolower(trim((string)($data['email'] ?? ''))); $pass = (string)($data['password'] ?? '');
            $q = db()->prepare('SELECT id,password_hash FROM users WHERE email=?'); $q->execute([$email]); $u = $q->fetch();
            if (!$u || !password_verify($pass, $u['password_hash'])) { usleep(500000); json_out(['ok'=>false,'error'=>'Identifiants incorrects.'], 401); }
            session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id']; unset($_SESSION['admin']);
            db()->prepare('UPDATE users SET last_seen=? WHERE id=?')->execute([now_sql(), $u['id']]);
            log_event((int)$u['id'], 'connexion'); json_out(['ok'=>true]);
        }
        if ($action === 'logout') {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']); }
            session_destroy(); json_out(['ok'=>true]);
        }
        if ($action === 'state') {
            $u = require_user();
            $q = db()->prepare('SELECT role,content,created_at FROM messages WHERE user_id=? ORDER BY id ASC LIMIT 600'); $q->execute([(int)$u['id']]);
            db()->prepare('UPDATE users SET last_seen=? WHERE id=?')->execute([now_sql(), $u['id']]);
            json_out(['ok'=>true,'state'=>user_state($u),'messages'=>$q->fetchAll(),'keys'=>count(get_keys())]);
        }
        if ($action === 'chat') {
            $u = require_user(); $uid = (int)$u['id'];
            $message = safe_text((string)($data['message'] ?? ''), 5000);
            if ($message === '') json_out(['ok'=>false,'error'=>'Écrivez votre message.'], 422);
            if (microtime(true) - (float)($_SESSION['last_chat'] ?? 0) < 0.8) json_out(['ok'=>false,'error'=>'Un instant, un message à la fois.'], 429);
            $_SESSION['last_chat'] = microtime(true);
            session_write_close(); // ne bloque pas les autres requêtes pendant les appels IA
            db()->prepare('INSERT INTO messages(user_id,role,content,created_at) VALUES(?,?,?,?)')->execute([$uid,'user',$message,now_sql()]);
            $mid = (int)db()->lastInsertId();
            $history = load_history($uid);
            $profile = jd($u['profile_json']); $cov = clean_coverage(jd($u['coverage_json'])); $scores = clean_scores(jd($u['scores_json'])); $insights = jd($u['insights_json']);
            $before = overall_completeness($profile, $cov);
            $ukeys = user_keys_of($u);
            $moderation = is_rude($message);
            if ($moderation) log_event($uid, 'moderation');
            /* [ADDON] require_once __DIR__.'/addon_ia.php'; — pré-traitement du message, mémoire longue, agents spécialisés */
            $nU = count(array_filter($history, fn($h)=>($h['role'] ?? '') === 'user'));
            $res = agnes_parallel([
                'reply'    => ['messages'=>$moderation ? moderation_messages($history, $profile, $insights) : reply_messages($history, $profile, $cov, $scores, (string)$u['status']), 'max_tokens'=>($nU === 11 ? 2000 : 800), 'temperature'=>0.65, 'timeout'=>($nU === 11 ? 70 : 50)],
                'analysis' => ['messages'=>analysis_messages($history, $profile, $cov, $scores, $insights), 'max_tokens'=>2800, 'temperature'=>0.2, 'timeout'=>60],
            ], $ukeys);
            if (!$res['reply']['ok']) {
                db()->prepare('DELETE FROM messages WHERE id=?')->execute([$mid]);
                $err = $res['reply']['error'] ?? '';
                $msg = !get_keys() ? "HAL 9000 n'est pas configuré : l'administrateur doit ajouter les clés API (fichier .env)."
                     : "HAL 9000 est momentanément indisponible (code ".(int)$res['reply']['http']."). Votre message n'a pas été perdu : renvoyez-le.";
                log_event($uid, 'erreur_ia', ['http'=>$res['reply']['http'] ?? 0, 'detail'=>safe_text((string)$err, 160)]);
                json_out(['ok'=>false,'error'=>$msg,'state'=>user_state(fetch_user($uid))], 502);
            }
            $rep = parse_reply((string)$res['reply']['content']); $answer = $rep['message'];
            $nUser = count(array_filter($history, fn($h)=>($h['role'] ?? '') === 'user'));
            if ($nUser >= 1 && $nUser <= 10) {
                $it = INTERVIEW[$nUser - 1];
                if ($rep['qcm'] === null) $rep['qcm'] = ['question'=>"Pour affiner votre réponse :", 'options'=>$it['qcm']];
            }
            if ($nUser >= 11 && $rep['qcm'] === null) {
                $wk = weakest($cov + array_fill_keys(array_keys(DOMAINS), 0), 1)[0] ?? 'objectifs';
                $rq = REFINE_QCMS[$wk] ?? reset(REFINE_QCMS);
                $rep['qcm'] = ['question'=>$rq['question'], 'options'=>$rq['options']];
            }
            $now = now_sql();
            db()->prepare('INSERT INTO messages(user_id,role,content,created_at) VALUES(?,?,?,?)')->execute([$uid,'assistant',$answer,$now]);
            $analysisOk = run_analysis($u, $res['analysis']);
            if (!$analysisOk) {
                $analysisOk = run_analysis(fetch_user($uid) ?: $u);
                if (!$analysisOk) log_event($uid, 'analyse_echec', ['http'=>$res['analysis']['http'] ?? 0]);
            }
            if ($nUser >= 1) {
                $freshB = fetch_user($uid); $covB = clean_coverage(jd($freshB['coverage_json']));
                foreach (interview_coverage(min($nUser, 10)) as $d => $v) $covB[$d] = max($covB[$d] ?? 0, $v);
                if ($nUser >= 11) foreach (array_keys(DOMAINS) as $d) $covB[$d] = max($covB[$d] ?? 0, 50);
                save_analysis($uid, jd($freshB['profile_json']), $covB, clean_scores(jd($freshB['scores_json'])), jd($freshB['insights_json']));
            }
            if ($nUser === 11) run_deep_analysis($u);
            if ($u['status'] !== 'brouillon') log_event($uid, 'fiche_enrichie_apres_soumission');
            log_event($uid, 'message_ia', ['chars'=>mb_strlen($message)]);
            $fresh = fetch_user($uid);
            if (($nUser === 3 || $nUser === 7) && !empty(jd($fresh['profile_json']))) {
                session_write_close();
                $rc = agnes_parallel(['courses'=>['messages'=>courses_messages($fresh), 'max_tokens'=>1800, 'temperature'=>0.5, 'timeout'=>60, 'pin'=>2]], user_keys_of($fresh));
                if ($rc['courses']['ok']) {
                    $jrc = parse_json_loose($rc['courses']['content']);
                    $lrc = clean_courses(is_array($jrc['courses'] ?? null) ? $jrc['courses'] : []);
                    if ($lrc) db()->prepare('UPDATE users SET courses_json=? WHERE id=?')->execute([json_encode(array_slice($lrc, 0, 9), JSON_UNESCAPED_UNICODE), $uid]);
                    log_event($uid, 'cours_auto', ['etape'=>$nUser]);
                }
                $fresh = fetch_user($uid);
            }
            $st = user_state($fresh);
            $coursesStale = $st['messages_count'] >= 2 && $analysisOk && (empty($st['courses']) || $st['messages_count'] % 3 === 0);
            json_out(['ok'=>true,'answer'=>$answer,'qcm'=>$rep['qcm'],'created_at'=>$now,'state'=>$st,'analysis_ok'=>$analysisOk,'courses_stale'=>$coursesStale,'delta'=>$st['completeness'] - $before]);
        }
        if ($action === 'reanalyze') {
            $u = require_user(); session_write_close();
            $before = overall_completeness(jd($u['profile_json']), clean_coverage(jd($u['coverage_json'])));
            $ok = run_analysis($u);
            if ($ok) { $ci = jd($u['insights_json']); if (empty($ci['opportunite']['cout_estime'])) run_deep_analysis(fetch_user((int)$u['id']) ?: $u); }
            $st = user_state(fetch_user((int)$u['id']));
            json_out(['ok'=>true,'analysis_ok'=>$ok,'state'=>$st,'delta'=>$st['completeness'] - $before,'courses_stale'=>$ok && $st['messages_count'] >= 2 && empty($st['courses'])]);
        }
        if ($action === 'sync') {
            $u = require_user();
            db()->prepare('UPDATE users SET last_seen=? WHERE id=?')->execute([now_sql(), $u['id']]);
            json_out(['ok'=>true,'state'=>user_state(fetch_user((int)$u['id']))]);
        }
        if ($action === 'courses') {
            $u = require_user(); $uid = (int)$u['id']; session_write_close();
            /* [ADDON] require_once __DIR__.'/addon_cours.php'; — catalogue partagé, parcours imposés, certifications de niche */
            if (user_message_count($uid) < 2) json_out(['ok'=>true,'state'=>user_state($u)]);
            $r = agnes_parallel(['courses'=>['messages'=>courses_messages($u), 'max_tokens'=>1800, 'temperature'=>0.5, 'timeout'=>60, 'pin'=>2]], user_keys_of($u));
            $err = null;
            if ($r['courses']['ok']) {
                $j = parse_json_loose($r['courses']['content']); $list = clean_courses(is_array($j['courses'] ?? null) ? $j['courses'] : []);
                if ($list) {
                    db()->prepare('UPDATE users SET courses_json=? WHERE id=?')->execute([json_encode(array_slice($list, 0, 9), JSON_UNESCAPED_UNICODE), $uid]);
                }
                else $err = 'Propositions illisibles, réessayez.';
            } else $err = 'HAL 9000 prépare vos cours… réessayez dans un instant.';
            json_out(['ok'=>true,'state'=>user_state(fetch_user($uid)),'warn'=>$err]);
        }
        if ($action === 'course_request') {
            $u = require_user(); $uid = (int)$u['id'];
            $title = safe_text((string)($data['title'] ?? ''), 120); $goal = safe_text((string)($data['goal'] ?? ''), 600);
            if ($title === '' && $goal === '') json_out(['ok'=>false,'error'=>'Décrivez le cours souhaité.'], 422);
            if ($title === '') $title = mb_substr($goal, 0, 60);
            $profile = jd($u['profile_json']);
            session_write_close();
            $system = "Tu es le moteur pédagogique de HAL 9000 (VOANH ACADEMY). L'apprenant DEMANDE un cours précis. Transforme sa demande en un TUTORIEL PRATIQUE de A à Z : chaque chapitre est une étape concrète qu'il exécute (installation, code, configuration, test), jamais de théorie. À la fin du cours, il sait VRAIMENT le faire et l'avoir installé/fait fonctionner. Sujets légitimes et éducatifs uniquement. ".
                "Réponds UNIQUEMENT par un JSON : {\"course\":{\"title\":\"\",\"level\":\"débutant|intermédiaire|avancé\",\"duration\":\"ex. 4 h\",\"why\":\"1-2 phrases\",\"objective\":\"livrable concret installé et fonctionnel\",\"chapters\":[{\"title\":\"\",\"summary\":\"1 phrase : l'étape concrète réalisée\"}]}} avec 4 à 5 chapitres. En français.";
            $user = "DEMANDE=".json_encode(['titre'=>$title,'objectif'=>$goal], JSON_UNESCAPED_UNICODE)."\nPROFIL=".json_encode(jd($u['profile_json']), JSON_UNESCAPED_UNICODE)."\nOBJECTIF PRIORITAIRE=".(string)($profile['objectifs'] ?? '');
            $r = agnes_parallel(['c'=>['messages'=>[['role'=>'system','content'=>$system],['role'=>'user','content'=>$user]], 'max_tokens'=>1200, 'temperature'=>0.5, 'timeout'=>60]], user_keys_of($u));
            if (!$r['c']['ok']) json_out(['ok'=>false,'error'=>'HAL 9000 est indisponible, réessayez dans un instant.'], 502);
            $j = parse_json_loose($r['c']['content']); $c = is_array($j['course'] ?? null) ? $j['course'] : $j;
            $list = clean_courses([$c]);
            if (!$list) json_out(['ok'=>false,'error'=>"Je n'ai pas pu construire ce cours, reformulez-le."], 502);
            $list[0]['requested'] = true;
            $courses = jd($u['courses_json']); array_unshift($courses, $list[0]);
            db()->prepare('UPDATE users SET courses_json=? WHERE id=?')->execute([json_encode(array_slice($courses, 0, 8), JSON_UNESCAPED_UNICODE), $uid]);
            log_event($uid, 'cours_demande', ['titre'=>$list[0]['title']]);
            json_out(['ok'=>true,'state'=>user_state(fetch_user($uid))]);
        }
        if ($action === 'course_open') {
            $u = require_user(); $uid = (int)$u['id']; $ckey = preg_replace('/[^a-f0-9]/', '', (string)($data['ckey'] ?? ''));
            $q = db()->prepare('SELECT * FROM courses WHERE user_id=? AND ckey=?'); $q->execute([$uid, $ckey]); $course = $q->fetch();
            if (!$course) {
                $summary = null; foreach (jd($u['courses_json']) as $c) if (($c['id'] ?? '') === $ckey) $summary = $c;
                if (!$summary) json_out(['ok'=>false,'error'=>'Cours introuvable. Actualisez la liste.'], 404);
                db()->prepare('INSERT INTO courses(user_id,ckey,title,summary_json,created_at,updated_at) VALUES(?,?,?,?,?,?)')
                    ->execute([$uid,$ckey,$summary['title'],json_encode($summary, JSON_UNESCAPED_UNICODE),now_sql(),now_sql()]);
                $q->execute([$uid, $ckey]); $course = $q->fetch();
            }
            $summary = jd($course['summary_json']); $chapters = jd($course['chapters_json']);
            if (!$chapters) {
                session_write_close();
                $total = count($summary['chapters'] ?? []); $jobs = [];
                for ($i = 0; $i < $total; $i++) $jobs["c$i"] = ['messages'=>chapter_messages($u, $summary, $i, $total), 'max_tokens'=>2000, 'temperature'=>0.5, 'timeout'=>75];
                $r = agnes_parallel($jobs, user_keys_of($u)); $chapters = [];
                for ($i = 0; $i < $total; $i++) {
                    $t = $summary['chapters'][$i]['title'] ?? 'Chapitre '.($i+1);
                    $chapters[] = $r["c$i"]['ok'] ? clean_chapter($r["c$i"]['content'], $t) : ['title'=>$t,'error'=>true,'content'=>'','key_points'=>[],'exercise'=>''];
                }
                db()->prepare('UPDATE courses SET chapters_json=?,updated_at=? WHERE id=?')->execute([json_encode($chapters, JSON_UNESCAPED_UNICODE), now_sql(), $course['id']]);
                log_event($uid, 'cours_genere', ['titre'=>$course['title']]);
            }
            $q = db()->prepare('SELECT role,content,created_at FROM course_msgs WHERE course_id=? ORDER BY id ASC LIMIT 200'); $q->execute([$course['id']]);
            json_out(['ok'=>true,'course'=>['id'=>(int)$course['id'],'title'=>$course['title'],'summary'=>$summary,'chapters'=>$chapters],'messages'=>$q->fetchAll(),'state'=>user_state(fetch_user($uid))]);
        }
        if ($action === 'course_chapter') {
            $u = require_user(); $uid = (int)$u['id']; $id = (int)($data['id'] ?? 0); $i = (int)($data['index'] ?? 0);
            $q = db()->prepare('SELECT * FROM courses WHERE id=? AND user_id=?'); $q->execute([$id, $uid]); $course = $q->fetch();
            if (!$course) json_out(['ok'=>false,'error'=>'Cours introuvable.'], 404);
            session_write_close();
            $summary = jd($course['summary_json']); $chapters = jd($course['chapters_json']); $total = count($summary['chapters'] ?? []);
            if ($i < 0 || $i >= $total) json_out(['ok'=>false,'error'=>'Chapitre invalide.'], 422);
            $r = agnes_parallel(['c'=>['messages'=>chapter_messages($u, $summary, $i, $total), 'max_tokens'=>2000, 'temperature'=>0.5, 'timeout'=>75]], user_keys_of($u));
            if (!$r['c']['ok']) json_out(['ok'=>false,'error'=>'HAL 9000 est indisponible, réessayez dans un instant.'], 502);
            $chapters[$i] = clean_chapter($r['c']['content'], (string)($summary['chapters'][$i]['title'] ?? 'Chapitre '.($i+1)));
            db()->prepare('UPDATE courses SET chapters_json=?,updated_at=? WHERE id=?')->execute([json_encode(array_values($chapters), JSON_UNESCAPED_UNICODE), now_sql(), $id]);
            json_out(['ok'=>true,'chapter'=>$chapters[$i]]);
        }
        if ($action === 'course_ask') {
            $u = require_user(); $uid = (int)$u['id']; $id = (int)($data['id'] ?? 0); $i = (int)($data['chapter'] ?? 0);
            $question = safe_text((string)($data['question'] ?? ''), 2000);
            if ($question === '') json_out(['ok'=>false,'error'=>'Posez votre question.'], 422);
            $q = db()->prepare('SELECT * FROM courses WHERE id=? AND user_id=?'); $q->execute([$id, $uid]); $course = $q->fetch();
            if (!$course) json_out(['ok'=>false,'error'=>'Cours introuvable.'], 404);
            session_write_close();
            $chapters = jd($course['chapters_json']); $ch = $chapters[$i] ?? ($chapters[0] ?? []);
            $q = db()->prepare('SELECT role,content FROM course_msgs WHERE course_id=? ORDER BY id DESC LIMIT 12'); $q->execute([$id]); $hist = array_reverse($q->fetchAll());
            $system = "Tu es HAL 9000, tuteur interactif du VOANH ACADEMY. Tu réponds aux questions de l'apprenant sur le cours « ".$course['title']." », en t'appuyant sur le chapitre en cours. ".
                "Réponses claires et concises (jusqu'à ~200 mots), en français, markdown léger, exemples concrets, ton encourageant. Si la personne demande « Teste-moi », pose UNE question de vérification à la fois et corrige sa réponse ensuite. ".
                "Reste dans le cadre pédagogique légitime (en cybersécurité : défensif, éthique, légal ; pas de code malveillant opérationnel). Adapte-toi à son niveau : ".json_encode(jd($u['insights_json']), JSON_UNESCAPED_UNICODE)."\nCHAPITRE EN COURS : ".json_encode(['titre'=>$ch['title'] ?? '', 'contenu'=>mb_substr((string)($ch['content'] ?? ''), 0, 3500)], JSON_UNESCAPED_UNICODE);
            $m = [['role'=>'system','content'=>$system]]; foreach ($hist as $h) $m[] = ['role'=>$h['role'],'content'=>$h['content']]; $m[] = ['role'=>'user','content'=>$question];
            $r = agnes_parallel(['a'=>['messages'=>$m,'max_tokens'=>900,'temperature'=>0.5,'timeout'=>50]], user_keys_of($u));
            if (!$r['a']['ok']) json_out(['ok'=>false,'error'=>'HAL 9000 est indisponible, renvoyez votre question.'], 502);
            $ans = strip_tech_blocks($r['a']['content']); $now = now_sql();
            $ins = db()->prepare('INSERT INTO course_msgs(course_id,user_id,role,content,created_at) VALUES(?,?,?,?,?)');
            $ins->execute([$id,$uid,'user',$question,$now]); $ins->execute([$id,$uid,'assistant',$ans,$now]);
            json_out(['ok'=>true,'answer'=>$ans,'created_at'=>$now]);
        }
        if ($action === 'save_profile') {
            $u = require_user(); $uid = (int)$u['id'];
            $p = $data['profile'] ?? []; if (!is_array($p)) json_out(['ok'=>false,'error'=>'Profil invalide.'], 422);
            $profile = jd($u['profile_json']);
            foreach (array_keys(PROFILE_FIELDS) as $k) if (array_key_exists($k, $p)) {
                $v = safe_text(is_scalar($p[$k]) ? (string)$p[$k] : '', 3000);
                if ($v === '') unset($profile[$k]); else $profile[$k] = $v;
            }
            save_analysis($uid, $profile, clean_coverage(jd($u['coverage_json'])), clean_scores(jd($u['scores_json'])), jd($u['insights_json']));
            log_event($uid, 'profil_modifie'); json_out(['ok'=>true,'state'=>user_state(fetch_user($uid))]);
        }
        if ($action === 'save_user_keys') {
            $u = require_user(); $uid = (int)$u['id'];
            $raw = (string)($data['keys'] ?? '');
            $keys = [];
            foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $k) { $k = trim($k); if (strlen($k) >= 8 && strlen($k) <= 300 && !str_contains($k, "'")) $keys[] = $k; }
            $keys = array_slice(array_values(array_unique($keys)), 0, 20);
            $enc = '';
            if ($keys) { $iv = random_bytes(12); $tag = ''; $c = openssl_encrypt(json_encode($keys), 'aes-256-gcm', app_secret(), OPENSSL_RAW_DATA, $iv, $tag); $enc = base64_encode($iv.$tag.$c); }
            db()->prepare('UPDATE users SET user_keys=?,updated_at=? WHERE id=?')->execute([$enc, now_sql(), $uid]);
            log_event($uid, 'cles_personnelles', ['n'=>count($keys)]);
            json_out(['ok'=>true,'state'=>user_state(fetch_user($uid))]);
        }
        if ($action === 'course_feedback') {
            $u = require_user(); $uid = (int)$u['id'];
            $fb = safe_text((string)($data['feedback'] ?? ''), 2000);
            if ($fb === '') json_out(['ok'=>false,'error'=>'Écrivez votre avis global.'], 422);
            db()->prepare('UPDATE users SET course_feedback=?,updated_at=? WHERE id=?')->execute([$fb, now_sql(), $uid]);
            session_write_close();
            $r = agnes_parallel(['courses'=>['messages'=>courses_messages(fetch_user($uid) ?: $u), 'max_tokens'=>1800, 'temperature'=>0.5, 'timeout'=>60, 'pin'=>2]], user_keys_of($u));
            $err = null;
            if ($r['courses']['ok']) {
                $j = parse_json_loose($r['courses']['content']); $list = clean_courses(is_array($j['courses'] ?? null) ? $j['courses'] : []);
                if ($list) db()->prepare('UPDATE users SET courses_json=? WHERE id=?')->execute([json_encode(array_slice($list, 0, 9), JSON_UNESCAPED_UNICODE), $uid]);
                else $err = 'Propositions illisibles, réessayez.';
            } else $err = 'HAL 9000 refond vos cours… réessayez dans un instant.';
            log_event($uid, 'cours_avis_global');
            json_out(['ok'=>true,'state'=>user_state(fetch_user($uid)),'warn'=>$err]);
        }
        if ($action === 'submit_code') {
            /* [ADDON] require_once __DIR__.'/addon_blocs.php'; — validation collective du code, badges contributeur */
            $u = require_user(); $uid = (int)$u['id'];
            $title = safe_text((string)($data['title'] ?? ''), 120); $niche = safe_text((string)($data['niche'] ?? ''), 120);
            $code = (string)($data['code'] ?? ''); if (mb_strlen($code) > 100000) $code = mb_substr($code, 0, 100000);
            if ($title === '' || trim($code) === '') json_out(['ok'=>false,'error'=>'Titre et code sont obligatoires.'], 422);
            db()->prepare('INSERT INTO submissions(user_id,title,niche,code,created_at) VALUES(?,?,?,?,?)')->execute([$uid,$title,$niche,$code,now_sql()]);
            log_event($uid, 'code_soumis', ['titre'=>$title]);
            json_out(['ok'=>true,'state'=>user_state(fetch_user($uid))]);
        }
        if ($action === 'submit') {
            $u = require_user(); $uid = (int)$u['id']; $st = user_state($u);
            if ($u['status'] !== 'brouillon') json_out(['ok'=>false,'error'=>'Votre dossier est déjà soumis.'], 409);
            if (!$st['can_submit']) json_out(['ok'=>false,'error'=>"Votre entretien n'est pas encore assez complet : atteignez au moins {$st['min_cover']} % de radiographie et répondez à plusieurs questions de HAL 9000."], 422);
            $now = now_sql(); $due = date('Y-m-d H:i:s', strtotime('+'.$CONFIG['review_days'].' days'));
            db()->prepare("UPDATE users SET status='en_attente',submitted_at=?,due_at=?,updated_at=? WHERE id=?")->execute([$now,$due,$now,$uid]);
            log_event($uid, 'dossier_soumis', ['due_at'=>$due]); json_out(['ok'=>true,'state'=>user_state(fetch_user($uid))]);
        }
        if ($action === 'delete_account') {
            $u = require_user(); $q = db()->prepare('SELECT password_hash FROM users WHERE id=?'); $q->execute([$u['id']]);
            if (!password_verify((string)($data['password'] ?? ''), (string)$q->fetchColumn())) json_out(['ok'=>false,'error'=>'Mot de passe incorrect.'], 401);
            db()->prepare('DELETE FROM users WHERE id=?')->execute([$u['id']]); log_event(null, 'compte_supprime_par_membre');
            $_SESSION = []; session_destroy(); json_out(['ok'=>true]);
        }

        /* [ADDON] require_once __DIR__.'/addon_admin.php'; — futur espace professeur : page séparée incluse ici */
        json_out(['ok'=>false,'error'=>'Action inconnue.'], 404);
    } catch (Throwable $e) {
        error_log('[VOANH ACADEMY] '.$e->getMessage().' @'.$e->getLine());
        json_out(['ok'=>false,'error'=>'Une erreur serveur est survenue. Consultez le journal PHP.'], 500);
    }
}

$loggedUser = current_user();
$csrf = csrf_token();
$mode = $loggedUser ? 'member' : 'auth';
$boot = [
    'csrf'=>$csrf, 'mode'=>$mode, 'domains'=>DOMAINS, 'fields'=>PROFILE_FIELDS, 'dims'=>DIMS, 'dimsShort'=>DIMS_SHORT,
    'state'=>$loggedUser ? user_state($loggedUser) : null,
];
$JSON_FLAGS = JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE;
?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#ffffff">
<meta name="robots" content="noindex,nofollow">
<title>VOANH Academy — HAL 9000 · Votre espace</title>
<link rel="preconnect" href="https://cdn.jsdelivr.net">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
<style>
:root{
  --bg:#17191f;--bg2:#1d2027;--panel:#20242c;--panel2:#262b35;--line:#313845;--line2:#3d4656;
  --ink:#f2f4f8;--muted:#a8b3c5;--dim:#7d8798;
  --accent:#4f6df5;--accent2:#8b5cf6;--cyan:#4f6df5;--pink:#d6407f;--gold:#b07f22;--green:#178f62;--red:#d64545;--amber:#c07d17;--blue:#4f6df5;
  --grad:linear-gradient(135deg,#4f6df5,#8b5cf6);
  --r:16px;--top:62px;--safe-b:env(safe-area-inset-bottom,0px);--safe-t:env(safe-area-inset-top,0px);
  --shadow:0 1px 2px #00000040,0 8px 28px #00000055;--shadow-lg:0 24px 70px #00000088;
  --font:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;--display:"Space Grotesk",Inter,ui-sans-serif,system-ui,sans-serif;
}
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
html,body{margin:0;height:100%}
body{background:var(--bg);color:var(--ink);font:15px/1.55 var(--font);-webkit-font-smoothing:antialiased;display:flex;flex-direction:column;height:100vh;height:100dvh;overflow:hidden}
body.scroll{height:auto;min-height:100dvh;overflow:auto}
button,input,textarea,select{font:inherit;color:inherit}button{cursor:pointer}
::selection{background:#4f6df525}
::-webkit-scrollbar{width:9px;height:9px}::-webkit-scrollbar-thumb{background:#3d4656;border-radius:9px;border:2px solid var(--bg)}::-webkit-scrollbar-track{background:transparent}
.topbar{flex:none;height:calc(var(--top) + var(--safe-t));padding-top:var(--safe-t);display:flex;align-items:center;justify-content:space-between;gap:12px;padding-left:clamp(14px,3vw,36px);padding-right:clamp(14px,3vw,36px);background:#1d2027e6;backdrop-filter:blur(14px);border-bottom:1px solid var(--line);position:relative;z-index:20}
.brand{display:flex;align-items:center;gap:11px;min-width:0}
.logo{width:38px;height:38px;border-radius:12px;background:var(--grad);display:grid;place-items:center;color:#fff;font:800 19px var(--display);flex:none;box-shadow:0 6px 18px #4f6df540}
.brand b{display:block;font:700 13.5px var(--display);letter-spacing:.12em;white-space:nowrap;color:var(--ink)}
.brand small{display:block;color:var(--dim);font-size:9.5px;letter-spacing:.22em;font-weight:600;white-space:nowrap}
.top-right{display:flex;align-items:center;gap:10px;min-width:0}
.who{color:var(--muted);font-size:12.5px;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.btn{border:1px solid var(--line2);border-radius:12px;padding:11px 18px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;gap:8px;transition:transform .15s,box-shadow .2s,background .2s;white-space:nowrap;min-height:44px;background:var(--panel);color:var(--ink);box-shadow:0 1px 2px #1b24360a}
.btn:hover{transform:translateY(-1px);background:var(--panel2)}.btn:active{transform:none}.btn:disabled{opacity:.5;cursor:not-allowed;transform:none}
.btn.primary{background:var(--grad);color:#fff;border:0;box-shadow:0 8px 22px #4f6df535}
.btn.primary:hover{filter:brightness(1.05);background:var(--grad)}
.btn.ghost{background:transparent;box-shadow:none;border-color:var(--line2);color:var(--muted)}
.btn.ghost:hover{color:var(--ink);background:var(--panel2)}
.btn.danger{background:#d6454510;border-color:#d6454555;color:var(--red)}
.btn.danger:hover{background:#d6454518}
.btn.sm{padding:7px 12px;min-height:36px;font-size:13px;border-radius:10px}.btn.block{width:100%}
.pill{display:inline-flex;align-items:center;gap:6px;border-radius:99px;padding:5px 11px;background:var(--panel2);border:1px solid var(--line2);color:var(--muted);font-size:11px;font-weight:700;white-space:nowrap}
.pill.green{background:#178f6212;border-color:#178f6244;color:var(--green)}.pill.amber{background:#c07d1712;border-color:#c07d1744;color:var(--amber)}
.pill.cyan{background:#4f6df512;border-color:#4f6df544;color:var(--accent)}.pill.pink{background:#d6407f10;border-color:#d6407f44;color:var(--pink)}.pill.red{background:#d6454510;border-color:#d6454544;color:var(--red)}
.field{display:grid;gap:6px;margin:14px 0}
.field label{font-size:11px;font-weight:700;color:var(--muted);letter-spacing:.1em;text-transform:uppercase}
.field input,.field textarea,.field select{width:100%;border:1px solid var(--line2);background:#191c23;border-radius:12px;padding:13px 14px;outline:none;color:var(--ink);transition:border .2s,box-shadow .2s}
.field input:focus,.field textarea:focus,.field select:focus{border-color:var(--accent);box-shadow:0 0 0 3px #4f6df520}
.field textarea{min-height:110px;resize:vertical}
.eyebrow{font:700 11px var(--display);letter-spacing:.22em;text-transform:uppercase;color:var(--accent)}
.muted{color:var(--muted)}.small{font-size:12.5px}.hidden{display:none!important}
.alert{padding:12px 14px;border-radius:12px;margin:12px 0;font-size:13.5px;border:1px solid}
.alert.error{background:#d645450d;border-color:#d6454544;color:#b23434}.alert.ok{background:#178f620d;border-color:#178f6244;color:#0f7a51}
.notice{padding:12px 14px;border-radius:12px;background:#b07f220d;border:1px solid #b07f2230;color:#7d5a1a;font-size:12.5px;margin:14px 0}
.card{background:var(--panel);border:1px solid var(--line);border-radius:var(--r);padding:18px;box-shadow:var(--shadow)}
.card h2,.card h3{margin:0 0 6px;font-family:var(--display)}
.stack>*+*{margin-top:14px}

/* Auth */
.auth{flex:1;display:grid;grid-template-columns:1.1fr .9fr;min-height:calc(100dvh - var(--top))}
.auth-intro{padding:clamp(28px,6vw,90px);display:flex;flex-direction:column;justify-content:center;position:relative;overflow:hidden;background:linear-gradient(160deg,#eef2fe,#f8f9ff 55%,#f4f6fb)}
.auth-intro:before{content:"";position:absolute;width:560px;height:560px;right:-200px;top:-180px;border-radius:50%;border:1px solid #4f6df526;box-shadow:0 0 0 50px #4f6df508,0 0 0 100px #8b5cf606}
.auth-intro h1{font:700 clamp(32px,4.6vw,60px)/1.06 var(--display);margin:18px 0;letter-spacing:-.02em;color:var(--ink)}
.auth-intro h1 span{background:var(--grad);-webkit-background-clip:text;background-clip:text;color:transparent}
.auth-intro p{color:var(--muted);max-width:540px;font-size:16.5px}
.steps-intro{display:grid;gap:12px;margin-top:30px;max-width:540px}
.si{display:flex;gap:14px;align-items:flex-start;background:#fff;border:1px solid var(--line);border-radius:14px;padding:13px 15px;box-shadow:var(--shadow)}
.si i{flex:none;width:30px;height:30px;border-radius:10px;background:#4f6df512;border:1px solid #4f6df52e;display:grid;place-items:center;font:700 13px var(--display);color:var(--accent);font-style:normal}
.si b{display:block;font-size:14px}.si span{color:var(--muted);font-size:13px}
.auth-form{display:grid;place-items:center;padding:28px 18px}
.auth-box{width:min(440px,100%);background:#fff;border:1px solid var(--line);border-radius:22px;padding:clamp(20px,4vw,32px);box-shadow:var(--shadow-lg)}
.auth-box h2{font:700 27px var(--display);margin:6px 0 4px}
.tabs{display:flex;gap:4px;padding:4px;background:var(--panel2);border:1px solid var(--line);border-radius:13px;margin:20px 0}
.tab{flex:1;border:0;background:transparent;padding:10px;border-radius:10px;font-weight:700;color:var(--muted);min-height:42px}
.tab.active{background:#fff;color:var(--ink);box-shadow:0 2px 8px #1b243614}

/* Member layout */
.ribbon{flex:none;display:flex;align-items:center;gap:14px;padding:9px clamp(14px,3vw,36px);background:#fff;border-bottom:1px solid var(--line)}
.rb-step{flex:none;font:700 11px var(--display);letter-spacing:.16em;color:var(--accent);text-transform:uppercase}
.rb-main{flex:1;min-width:0}
.rb-title{font-weight:700;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.rb-sub{color:var(--muted);font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.bar{height:7px;background:#e8edf6;border-radius:99px;overflow:hidden}.bar>i{display:block;height:100%;background:var(--grad);border-radius:99px;transition:width .7s cubic-bezier(.2,.8,.2,1)}
.rb-bar{width:130px;flex:none}
main.member{flex:1;min-height:0;display:grid;grid-template-columns:minmax(0,1fr) clamp(360px,34vw,460px);grid-template-rows:minmax(0,1fr);gap:16px;padding:16px clamp(14px,3vw,36px)}
.chat{display:flex;flex-direction:column;min-height:0;padding:0;overflow:hidden}
.chat-head{flex:none;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:13px 18px;border-bottom:1px solid var(--line)}
.avatar{width:42px;height:42px;border-radius:13px;background:var(--grad);color:#fff;display:grid;place-items:center;font:800 16px var(--display);flex:none;position:relative}
.avatar:after{content:"";position:absolute;right:-2px;bottom:-2px;width:11px;height:11px;border-radius:50%;background:var(--green);border:2px solid #fff}
.avatar.hal{background:#10131c;color:#ff6d6d;font-size:19px}
.avatar.hal:after{background:var(--red);box-shadow:0 0 8px #d64545aa;animation:blink 2.4s infinite}
.live{flex:none;display:none;align-items:center;gap:8px;padding:6px 18px;font-size:12px;color:var(--accent);background:#4f6df508;border-bottom:1px solid #4f6df51e}
.live.on{display:flex}.live i{width:7px;height:7px;border-radius:50%;background:var(--accent);animation:blink 1.1s infinite}
.log{flex:1;min-height:0;overflow:auto;padding:18px;display:flex;flex-direction:column;gap:14px;scroll-behavior:smooth;overscroll-behavior:contain}
.msg{max-width:min(84%,760px);padding:12px 16px;border-radius:16px;white-space:pre-wrap;overflow-wrap:anywhere;animation:pop .25s ease both;line-height:1.55}
.msg.ai{align-self:flex-start;background:#fff;border:1px solid var(--line);border-top-left-radius:5px;box-shadow:var(--shadow)}
.msg.me{align-self:flex-end;background:var(--grad);color:#fff;border:0;border-top-right-radius:5px}
.msg.md{white-space:normal}
.msg time{display:block;font-size:10px;color:#8b97ad99;margin-top:6px}
.msg.me time{color:#ffffffaa}
.sys{align-self:center;text-align:center;color:var(--dim);font-size:11.5px;padding:2px 10px}
.typing{display:inline-flex;gap:5px;align-items:center;padding:4px 2px}.typing i{width:7px;height:7px;border-radius:50%;background:var(--accent);opacity:.35;animation:blink 1.2s infinite}.typing i:nth-child(2){animation-delay:.2s}.typing i:nth-child(3){animation-delay:.4s}
@keyframes blink{0%,80%,100%{opacity:.25;transform:translateY(0)}40%{opacity:1;transform:translateY(-3px)}}
@keyframes pop{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
.cta-banner{flex:none;margin:10px 18px 0;padding:12px 14px;border-radius:14px;border:1px solid #178f6240;background:#178f620a;display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap}
.cta-banner b{font-size:13.5px}.cta-banner .muted{font-size:12px}
.chips{flex:none;display:flex;gap:8px;overflow:auto;padding:10px 14px 0;scrollbar-width:none}.chips::-webkit-scrollbar{display:none}
#qcm{flex-wrap:wrap;overflow:visible;padding:8px 14px 2px}.qcm-q{width:100%;font-size:12.5px;font-weight:600;color:var(--ink);padding:2px 2px 0}.qcm-opt{cursor:pointer}
.chip{flex:none;border:1px solid var(--line2);background:#fff;color:var(--muted);border-radius:99px;padding:7px 13px;font-size:12.5px;font-weight:600;min-height:36px;box-shadow:0 1px 2px #1b243608}
.chip:hover{color:var(--accent);border-color:var(--accent)}
.compose{flex:none;display:flex;gap:10px;align-items:flex-end;padding:10px 12px calc(12px + var(--safe-b));background:#fff;border-top:1px solid var(--line)}
.compose textarea{flex:1;resize:none;min-height:48px;max-height:140px;border:1px solid var(--line2);background:var(--panel2);border-radius:14px;padding:13px 15px;outline:none;line-height:1.45}
.compose textarea:focus{border-color:var(--accent);box-shadow:0 0 0 3px #4f6df520;background:#191c23}
.send{width:48px;height:48px;border-radius:14px;border:0;background:var(--grad);color:#fff;font-size:20px;font-weight:800;flex:none;display:grid;place-items:center;box-shadow:0 6px 16px #4f6df538}
.send:disabled{opacity:.5}

/* Panneau latéral (onglets) */
.side{display:flex;flex-direction:column;min-height:0;min-width:0}
.stabs{flex:none;display:flex;gap:4px;padding:4px;background:#fff;border:1px solid var(--line);border-radius:14px;box-shadow:var(--shadow)}
.stab{flex:1;border:0;background:transparent;padding:9px 6px;border-radius:10px;font-weight:700;color:var(--muted);font-size:13px;min-height:40px;position:relative}
.stab.on{background:var(--panel2);color:var(--ink);box-shadow:inset 0 0 0 1px var(--line)}
.stab .dotb{position:absolute;top:7px;right:10px;width:8px;height:8px;border-radius:50%;background:var(--pink)}
.spanes{flex:1;min-height:0;overflow:auto;overscroll-behavior:contain;padding-right:2px;padding-bottom:6px;margin-top:12px}
.spane{display:none}.spane.on{display:block}

/* Radiographie */
.ring{--p:0;width:74px;height:74px;border-radius:50%;background:conic-gradient(var(--accent) calc(var(--p)*1%),#e8edf6 0);display:grid;place-items:center;flex:none;transition:background .6s}
.ring:before{content:attr(data-v);width:60px;height:60px;border-radius:50%;background:#fff;display:grid;place-items:center;font:700 16px var(--display);color:var(--ink)}
.ring.sm{width:92px;height:92px}.ring.sm:before{width:74px;height:74px;font-size:17px}
.flash{animation:flash 1.2s ease}@keyframes flash{0%{box-shadow:0 0 0 0 #4f6df566}100%{box-shadow:0 0 0 18px #4f6df500}}
.radar{width:100%;height:auto;display:block;max-height:340px}
.radar text{fill:#5a6a86;font:600 11px var(--font)}
.radar .ring-l{fill:none;stroke:#1b243612;stroke-width:1}
.radar .axis{stroke:#1b243610;stroke-width:1}
.radar .area{fill:url(#rg);stroke:var(--accent);stroke-width:2;stroke-linejoin:round;transition:all .6s}
.radar .dot{fill:var(--accent);stroke:#fff;stroke-width:2}
.dimrow{padding:9px 0;border-bottom:1px solid var(--line)}.dimrow:last-child{border:0}
.dimrow .t{display:flex;justify-content:space-between;gap:8px;font-size:13px}.dimrow .t b{font-weight:650}.dimrow .t span{font:700 12px var(--display);color:var(--accent)}
.dimrow .bar{margin:5px 0 3px}.dimrow small{color:var(--dim);font-size:11.5px;display:block;line-height:1.4}
.ins{margin-top:12px}.ins h4{margin:0 0 6px;font:700 11px var(--display);letter-spacing:.16em;text-transform:uppercase;color:var(--dim)}
.ins ul{margin:0;padding-left:18px}.ins li{margin:3px 0;font-size:13.5px}
.domain{display:grid;grid-template-columns:1fr auto;gap:4px 10px;padding:8px 0;border-bottom:1px solid var(--line)}
.domain:last-child{border:0}.domain b{font-size:13px}.domain span{font:700 12px var(--display);color:var(--muted)}.domain .bar{grid-column:1/-1}
.domain.focus b:after{content:" ← prochain";color:var(--accent);font-weight:600;font-size:11px}
.fiche-item{padding:11px 0;border-bottom:1px solid var(--line)}.fiche-item:last-child{border:0}
.fiche-item .fh{display:flex;justify-content:space-between;align-items:center;gap:8px}
.fiche-item strong{font-size:10.5px;letter-spacing:.12em;text-transform:uppercase;color:var(--dim)}
.fiche-item p{margin:4px 0 0;white-space:pre-wrap;overflow-wrap:anywhere;font-size:14px}
.link{border:0;background:none;color:var(--accent);font-size:12px;font-weight:700;padding:6px}
.fiche-item textarea{width:100%;margin-top:6px;border:1px solid var(--accent);background:#191c23;border-radius:10px;padding:10px;min-height:76px;outline:none;resize:vertical;font-size:16px}
.disc{font-size:11.5px;color:var(--dim);margin-top:10px;line-height:1.45}
.gauges{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:8px}
.gauge{border:1px solid var(--line);border-radius:14px;padding:12px 8px;text-align:center;background:var(--panel2)}
.gauge b{display:block;font:700 20px var(--display);color:var(--accent)}
.gauge span{font-size:11px;color:var(--muted);font-weight:600}
.gauge.g-green b{color:var(--green)}.gauge.g-pink b{color:var(--pink)}
.hbar{margin:8px 0}.hbar .t{display:flex;justify-content:space-between;font-size:12.5px;margin-bottom:4px}.hbar .t b{font-weight:650}
.termlist{display:flex;flex-direction:column;gap:6px}
.term{display:grid;grid-template-columns:minmax(0,1fr) 90px 34px;gap:10px;align-items:center;font-size:12.5px}
.term .bar{height:6px}
.termtag{display:inline-block;background:#4f6df50d;border:1px solid #4f6df52e;color:var(--accent);border-radius:99px;padding:3px 10px;font-size:12px;font-weight:600;margin:0 6px 6px 0}
.employerrow{display:flex;flex-wrap:wrap;gap:6px}
.fault-table{width:100%;border-collapse:collapse;font-size:13px}
.fault-table td{padding:7px 8px;border-bottom:1px solid var(--line)}
.fault-table td:first-child{font-weight:600;text-decoration:line-through;color:var(--red)}
.fault-table td:nth-child(2){color:var(--green);font-weight:600}
.fault-table td:last-child{color:var(--dim);font-size:11.5px;text-align:right}
.ia-rad{border:1px solid var(--line);border-radius:14px;padding:12px 14px;margin-bottom:10px;background:var(--panel2)}
.ia-rad b{display:block;margin-bottom:4px;font-size:13.5px}
.ia-rad p{margin:0;font-size:13px;color:var(--muted);line-height:1.5}
.path-i{display:flex;gap:10px;padding:8px 0;border-bottom:1px solid var(--line)}.path-i:last-child{border:0}
.path-i i{flex:none;width:24px;height:24px;border-radius:50%;background:#4f6df512;color:var(--accent);display:grid;place-items:center;font:700 12px var(--display);font-style:normal}
.path-i b{display:block;font-size:13px}.path-i span{font-size:12px;color:var(--muted)}

/* Cours */
.course{display:block;padding:16px;border:1px solid var(--line);border-radius:16px;background:#fff;box-shadow:var(--shadow);margin-bottom:12px;animation:pop .3s ease both}
.course h4{margin:0 0 6px;font:700 16px/1.25 var(--display)}
.course .meta{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px}
.course p{margin:0 0 8px;color:var(--muted);font-size:13.5px}
.course .objective{color:var(--ink);font-size:13px;background:#4f6df508;border:1px solid #4f6df522;border-radius:10px;padding:8px 10px}
.course ol{margin:8px 0 12px;padding-left:20px;font-size:13px;color:var(--muted)}.course li{margin:2px 0}
.isteps{display:flex;gap:4px;margin-top:8px}.istep{flex:1;height:9px;border-radius:5px;background:#e8edf6;transition:background .5s}.istep.on{background:var(--grad)}

.skel{height:120px;border-radius:16px;margin-bottom:12px;background:linear-gradient(90deg,#eef1f8 25%,#e2e7f2 50%,#eef1f8 75%);background-size:200% 100%;animation:sh 1.3s infinite}
@keyframes sh{to{background-position:-200% 0}}

/* Visionneuse de cours */
.cv{position:fixed;inset:0;z-index:70;background:var(--bg);display:none}
.cv.on{display:block}
.cv-in{max-width:900px;margin:0 auto;height:100%;display:flex;flex-direction:column}
.cv-top{flex:none;display:flex;align-items:center;gap:10px;padding:calc(10px + var(--safe-t)) 14px 10px;border-bottom:1px solid var(--line);background:#fff}
.cv-top b{flex:1;min-width:0;font:700 15px/1.25 var(--display);overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.cv-tabs{flex:none;display:flex;gap:6px;overflow:auto;padding:10px 14px;background:#fff;border-bottom:1px solid var(--line);scrollbar-width:none}.cv-tabs::-webkit-scrollbar{display:none}
.cv-tab{flex:none;border:1px solid var(--line2);background:#fff;border-radius:99px;padding:7px 14px;font-size:12.5px;font-weight:700;color:var(--muted);min-height:36px;white-space:nowrap}
.cv-tab.on{background:var(--grad);color:#fff;border-color:transparent}
.cv-body{flex:1;min-height:0;overflow:auto;padding:6px 16px 20px;overscroll-behavior:contain}
.cv-gen{display:grid;place-items:center;text-align:center;padding:50px 20px;color:var(--muted)}
.spin{width:38px;height:38px;border-radius:50%;border:3px solid #e4e9f2;border-top-color:var(--accent);animation:rot .9s linear infinite;margin:0 auto 14px}@keyframes rot{to{transform:rotate(360deg)}}
.prose{font-size:15.5px;line-height:1.7}.prose h3,.prose h4,.prose h5{font-family:var(--display);margin:20px 0 6px}.prose h3{font-size:20px}.prose h4{font-size:17px}
.prose p{margin:0 0 12px}.prose ul,.prose ol{padding-left:22px;margin:0 0 12px}.prose li{margin:4px 0}
.prose code{background:#eef1f8;border-radius:6px;padding:1px 6px;font:13px ui-monospace,Menlo,monospace;color:#3b3f66}
.prose pre{background:#151a29;color:#e8edf6;border-radius:12px;padding:12px;overflow:auto;margin:0 0 12px}.prose pre code{background:none;padding:0;color:inherit}
.kp{background:#4f6df508;border:1px solid #4f6df52e;border-radius:14px;padding:12px 14px;margin:14px 0}.kp b{display:block;font:700 11px var(--display);letter-spacing:.14em;text-transform:uppercase;color:var(--accent);margin-bottom:6px}.kp ul{margin:0;padding-left:18px}
.ex{background:#d6407f08;border:1px solid #d6407f30;border-radius:14px;padding:12px 14px;margin:14px 0}.ex b{display:block;font:700 11px var(--display);letter-spacing:.14em;text-transform:uppercase;color:var(--pink);margin-bottom:6px}
.qa{margin-top:20px;display:flex;flex-direction:column;gap:10px}
.qa h4{margin:0;font:700 11px var(--display);letter-spacing:.16em;text-transform:uppercase;color:var(--dim)}
.cv-chips{flex:none;display:flex;gap:8px;overflow:auto;padding:8px 14px 0;background:#fff;scrollbar-width:none}.cv-chips::-webkit-scrollbar{display:none}
.cv-compose{flex:none;display:flex;gap:10px;align-items:flex-end;padding:10px 12px calc(12px + var(--safe-b));background:#fff;border-top:1px solid var(--line)}
.cv-compose textarea{flex:1;resize:none;min-height:48px;max-height:120px;border:1px solid var(--line2);background:var(--panel2);border-radius:14px;padding:13px 15px;outline:none;font-size:16px}
.cv-compose textarea:focus{border-color:var(--accent);background:#fff}

/* Timeline dossier */
.tl{display:grid;margin:14px 0 4px}
.tl-i{display:grid;grid-template-columns:28px minmax(0,1fr);gap:12px;position:relative;padding-bottom:16px}
.tl-i:last-child{padding-bottom:0}
.tl-i:not(:last-child):before{content:"";position:absolute;left:13px;top:28px;bottom:0;width:2px;background:var(--line2)}
.tl-i.done:not(:last-child):before{background:var(--green)}
.dot{width:28px;height:28px;border-radius:50%;border:2px solid var(--line2);display:grid;place-items:center;font-size:12px;font-weight:800;background:#fff;color:var(--dim)}
.tl-i.done .dot{background:var(--green);border-color:var(--green);color:#fff}
.tl-i.cur .dot{border-color:var(--accent);color:var(--accent);box-shadow:0 0 0 5px #4f6df51c;animation:pulse 2s infinite}
@keyframes pulse{50%{box-shadow:0 0 0 9px #4f6df508}}
.tl-i b{display:block;font-size:14px}.tl-i span{color:var(--muted);font-size:12.5px;display:block}.tl-i.todo b{color:var(--dim)}
.big{font:700 34px/1 var(--display);background:var(--grad);-webkit-background-clip:text;background-clip:text;color:transparent}
.note{background:#4f6df508;border:1px solid #4f6df538;border-radius:14px;padding:14px;margin-top:12px;white-space:pre-wrap}
.note b{display:block;color:var(--accent);font-size:11px;letter-spacing:.14em;text-transform:uppercase;margin-bottom:6px}
.toast{position:fixed;left:50%;bottom:calc(76px + var(--safe-b));transform:translateX(-50%) translateY(20px);background:#1b2436ee;color:#fff;padding:10px 16px;border-radius:99px;font-size:13px;font-weight:600;z-index:90;opacity:0;pointer-events:none;transition:.3s;max-width:90vw;text-align:center}
.toast.on{opacity:1;transform:translateX(-50%)}

/* Nav mobile */
.nav{display:none;flex:none;padding:6px 8px calc(6px + var(--safe-b));background:#fffffffa;border-top:1px solid var(--line);gap:4px}
.nav button{flex:1;border:0;background:transparent;color:var(--dim);padding:6px 2px;border-radius:12px;font-size:10.5px;font-weight:700;display:grid;gap:2px;justify-items:center;position:relative;min-height:52px}
.nav button svg{width:21px;height:21px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.nav button.on{color:var(--accent);background:#4f6df50f}
.nav .badge{position:absolute;top:5px;right:calc(50% - 20px);width:9px;height:9px;border-radius:50%;background:var(--pink);box-shadow:0 0 0 2px #fff}

/* Responsive */
@media (max-width:999px){
  :root{--top:54px}
  html,body{overscroll-behavior:none}
  .brand small,.who{display:none}
  .auth{grid-template-columns:1fr}
  .auth-intro{padding:26px 20px 8px}.auth-intro h1{font-size:32px;margin:12px 0}.auth-intro p{font-size:15px}.steps-intro{display:none}.auth-intro:before{display:none}
  .ribbon{padding:8px 12px;gap:10px}.rb-bar,.rb-step{display:none}.rb-sub{white-space:normal;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
  main.member{display:block;padding:8px;position:relative}
  .chat,.side{height:100%}
  .chat.off,.side.off{display:none}
  .stabs{display:none}
  .nav{display:flex}
  .msg{max-width:92%}
  .chat-head{padding:10px 14px}.log{padding:14px 12px}.cta-banner{margin:10px 12px 0}
  .compose textarea,.field input,.field textarea,.field select,.fiche-item textarea{font-size:16px}
  .gauges{grid-template-columns:1fr 1fr}
  .adm{grid-template-columns:1fr}
  .sidebar{display:flex;gap:6px;overflow:auto;padding:8px 10px;border-right:0;border-bottom:1px solid var(--line)}.side-label{display:none}.sl{width:auto;white-space:nowrap;min-height:40px;padding:8px 14px}
  .kgrid{grid-template-columns:1fr 1fr}.two{grid-template-columns:1fr}
  .adm-main{padding:20px 14px 60px}.adm-main h1{font-size:26px}
  .prose{font-size:15px}
}
@media (max-width:999px) and (orientation:landscape) and (max-height:520px){.ribbon{display:none}.chat-head{display:none}.log{padding:8px 12px}.nav button{min-height:42px}.nav button svg{display:none}}
@media (max-width:420px){.btn{padding:10px 14px}.kgrid{grid-template-columns:1fr}.top-right .btn.sm{padding:6px 10px}.msg{font-size:14.5px}}
@media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}
</style>
</head>
<body class="<?= $mode === 'member' ? '' : 'scroll' ?>">

<header class="topbar">
  <div class="brand"><div class="logo">V</div><div><b>VOANH ACADEMY</b><small>VIBE CODING · CRÉATION COLLECTIVE</small></div></div>
  <div class="top-right" id="top-right"></div>
</header>

<div id="app" style="display:contents"></div>
<div class="toast" id="toast"></div>

<script>
const BOOT = <?= json_encode($boot, $JSON_FLAGS) ?>;
const CSRF = BOOT.csrf, DOMAINS = BOOT.domains, FIELDS = BOOT.fields, DIMS = BOOT.dims, DIMS_SHORT = BOOT.dimsShort;
const $ = (s, r=document) => r.querySelector(s), $$ = (s, r=document) => [...r.querySelectorAll(s)];
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
async function api(action, data = {}) {
  let r; try { r = await fetch('?api=' + encodeURIComponent(action), {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':CSRF}, body:JSON.stringify({...data, csrf:CSRF})}); }
  catch (e) { throw new Error('Connexion impossible. Vérifiez votre réseau.'); }
  let j; try { j = await r.json(); } catch (e) { throw new Error('Réponse serveur illisible (délai dépassé ?).'); }
  if (!r.ok || !j.ok) { const err = new Error(j.error || 'Erreur inconnue'); err.data = j; throw err; }
  return j;
}
const parseD = s => s ? new Date(String(s).replace(' ', 'T')) : null;
const fmtDate = s => { const d = parseD(s); return d ? d.toLocaleDateString('fr-FR', {day:'numeric', month:'long', year:'numeric'}) : '—'; };
const fmtDT = s => { const d = parseD(s); return d ? d.toLocaleString('fr-FR', {day:'2-digit', month:'2-digit', year:'2-digit', hour:'2-digit', minute:'2-digit'}) : '—'; };
const fmtT = s => { const d = parseD(s); return d ? d.toLocaleTimeString('fr-FR', {hour:'2-digit', minute:'2-digit'}) : ''; };
const STATUS_LABEL = {brouillon:'Entretien en cours', en_attente:'En attente d’analyse', en_analyse:'En cours d’analyse', reponse_prete:'Réponse disponible'};
const STATUS_CLASS = {brouillon:'', en_attente:'amber', en_analyse:'cyan', reponse_prete:'green'};
let toastT; function toast(m) { const t = $('#toast'); t.textContent = m; t.classList.add('on'); clearTimeout(toastT); toastT = setTimeout(() => t.classList.remove('on'), 3200); }

/* Markdown léger (échappé d'abord) */
function md(src) {
  const blocks = [];
  const t = esc(src).replace(/```[a-z]*\n?([\s\S]*?)```/gi, (m, c) => { blocks.push(c); return '@@B' + (blocks.length - 1) + '@@'; });
  const inl = s => s.replace(/`([^`]+)`/g, '<code>$1</code>').replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>').replace(/(^|[\s(])\*([^*\n]+)\*(?=[\s).,;:!?]|$)/g, '$1<i>$2</i>');
  let out = '', list = null; const close = () => { if (list) { out += '</' + list + '>'; list = null; } };
  for (const raw of t.split('\n')) {
    const l = raw.trimEnd(); let m;
    if ((m = l.trim().match(/^@@B(\d+)@@$/))) { close(); out += '<pre><code>' + blocks[+m[1]] + '</code></pre>'; continue; }
    if ((m = l.match(/^(#{1,4})\s+(.*)$/))) { close(); const n = Math.min(m[1].length + 2, 5); out += '<h' + n + '>' + inl(m[2]) + '</h' + n + '>'; continue; }
    if ((m = l.match(/^\s*[-*•]\s+(.*)$/))) { if (list !== 'ul') { close(); out += '<ul>'; list = 'ul'; } out += '<li>' + inl(m[1]) + '</li>'; continue; }
    if ((m = l.match(/^\s*\d+[.)]\s+(.*)$/))) { if (list !== 'ol') { close(); out += '<ol>'; list = 'ol'; } out += '<li>' + inl(m[1]) + '</li>'; continue; }
    if (!l.trim()) { close(); continue; }
    close(); out += '<p>' + inl(l) + '</p>';
  }
  close(); return out;
}

/* Graphique radar (SVG) */
let radarId = 0;
function radar(scores) {
  const keys = Object.keys(DIMS), n = keys.length, cx = 190, cy = 160, R = 92, id = 'rg' + (++radarId);
  const pt = (i, r) => { const a = -Math.PI / 2 + i * 2 * Math.PI / n; return [cx + r * Math.cos(a), cy + r * Math.sin(a)]; };
  const ring = f => keys.map((k, i) => pt(i, R * f).map(v => v.toFixed(1)).join(',')).join(' ');
  const has = Object.keys(scores || {}).length > 0;
  const poly = keys.map((k, i) => pt(i, R * ((scores[k]?.score ?? 0) / 100)).map(v => v.toFixed(1)).join(',')).join(' ');
  const dots = keys.map((k, i) => { if (scores[k] == null) return ''; const [x, y] = pt(i, R * (scores[k].score / 100)); const o = 0.35 + 0.65 * (scores[k].confidence / 100); return '<circle class="dot" cx="' + x.toFixed(1) + '" cy="' + y.toFixed(1) + '" r="4.5" style="opacity:' + o.toFixed(2) + '"/>'; }).join('');
  const axes = keys.map((k, i) => { const [x, y] = pt(i, R); return '<line class="axis" x1="' + cx + '" y1="' + cy + '" x2="' + x.toFixed(1) + '" y2="' + y.toFixed(1) + '"/>'; }).join('');
  const labels = keys.map((k, i) => {
    const [x, y] = pt(i, R + 18), a = -Math.PI / 2 + i * 2 * Math.PI / n, c = Math.cos(a), s = Math.sin(a);
    const anchor = c > 0.3 ? 'start' : c < -0.3 ? 'end' : 'middle', dy = s > 0.5 ? 12 : s < -0.5 ? -3 : 4;
    return '<text x="' + x.toFixed(1) + '" y="' + (y + dy).toFixed(1) + '" text-anchor="' + anchor + '">' + esc(DIMS_SHORT[k]) + (scores[k] ? ' · ' + scores[k].score : '') + '</text>';
  }).join('');
  return '<svg class="radar" viewBox="0 0 380 330" role="img" aria-label="Radiographie : graphique radar"><defs><radialGradient id="' + id + '"><stop offset="0" stop-color="#4f6df5" stop-opacity=".4"/><stop offset="1" stop-color="#8b5cf6" stop-opacity=".18"/></radialGradient></defs>' +
    [0.25, 0.5, 0.75, 1].map(f => '<polygon class="ring-l" points="' + ring(f) + '"/>').join('') + axes +
    (has ? '<polygon class="area" style="fill:url(#' + id + ')" points="' + poly + '"/>' + dots : '') + labels + '</svg>';
}

/* ================== AUTH ================== */
function renderAuth() {
  $('#top-right').innerHTML = '';
  $('#app').innerHTML = `
  <div class="auth">
    <section class="auth-intro">
      <div class="eyebrow">Vibe coding · Création collective humaine + IA</div>
      <h1>Rejoignez la plus grande <span>création collective</span> du monde.</h1>
      <p>HAL 9000, notre intelligence de bord — oui, celle de « 2001, l'Odyssée de l'espace », réparée, relue et reprogrammée dans l'esprit des trois lois de la robotique d'Isaac Asimov — mène avec vous un entretien de 10 questions (avec QCM pour aller vite), dresse votre radiographie, estime ce que votre projet coûterait sans nous, ce que fait la concurrence, et ce que vous pouvez faire gratuitement. Puis il vous branche sur les cours et les équipes qui correspondent à votre objectif. Chacun apprend, crée des blocs qui s'ajoutent au corps final : applications, cours et services, en open source collectif.</p>
      <div class="steps-intro">
        <div class="si"><i>1</i><div><b>Entretien avec HAL 9000</b><span>Des questions vivantes et concrètes, depuis votre téléphone ou votre ordinateur.</span></div></div>
        <div class="si"><i>2</i><div><b>Votre radiographie en direct</b><span>Vos chances, votre marché, vos forces — et des cours liés à votre but prioritaire.</span></div></div>
        <div class="si"><i>3</i><div><b>Dossier traité sous 7 jours maximum</b><span>Vous rejoignez ensuite votre bloc collectif. Revenez ici : votre statut est toujours visible.</span></div></div>
      </div>
    </section>
    <section class="auth-form"><div class="auth-box">
      <div class="eyebrow">Espace membre</div><h2>Créez votre espace</h2><div class="muted small">Inscription en 30 secondes — HAL 9000 vous prend en charge ensuite.</div>
      <div class="tabs"><button class="tab active" data-t="register">Inscription</button><button class="tab" data-t="login">Connexion</button></div>
      <div id="auth-err" class="alert error hidden"></div>
      <form id="f-login" class="hidden"><div class="field"><label>Adresse e-mail</label><input name="email" type="email" autocomplete="email" required placeholder="vous@exemple.fr"></div>
        <div class="field"><label>Mot de passe</label><input name="password" type="password" autocomplete="current-password" required></div>
        <button class="btn primary block">Se connecter</button></form>
      <form id="f-register"><div class="field"><label>Adresse e-mail</label><input name="email" type="email" autocomplete="email" required placeholder="vous@exemple.fr"></div>
        <div class="field"><label>Téléphone (facultatif)</label><input name="phone" type="tel" autocomplete="tel"></div>
        <div class="field"><label>Mot de passe (10 caractères minimum)</label><input name="password" type="password" autocomplete="new-password" minlength="10" required></div>
        <div class="notice">En créant votre compte, vous acceptez que vos réponses et vos échanges avec HAL 9000 soient enregistrés dans votre dossier personnel et consultables par l’équipe pédagogique autorisée. Vous pouvez corriger ou supprimer vos données à tout moment.</div>
        <button class="btn primary block">Créer mon espace</button></form>
    </div></section>
  </div>
`;
  $$('.tab').forEach(b => b.onclick = () => {
    $$('.tab').forEach(x => x.classList.toggle('active', x === b));
    $('#f-login').classList.toggle('hidden', b.dataset.t !== 'login'); $('#f-register').classList.toggle('hidden', b.dataset.t !== 'register'); $('#auth-err').classList.add('hidden');
  });
  const submit = (form, action, errEl) => form.addEventListener('submit', async e => {
    e.preventDefault(); const btn = form.querySelector('button'); btn.disabled = true;
    try { await api(action, Object.fromEntries(new FormData(form))); location.reload(); }
    catch (err) { errEl.textContent = err.message; errEl.classList.remove('hidden'); btn.disabled = false; }
  });
  submit($('#f-login'), 'login', $('#auth-err')); submit($('#f-register'), 'register', $('#auth-err'));
}

/* ================== MEMBRE ================== */
let S = BOOT.state, sending = false, view = 'chat', lastSide = 'radio', coursesLoading = false, CV = null, reanalyzed = false, hasNewCourses = false, QCM = null;
const INTRO = "Bonjour, je suis HAL 9000.\n\nVous vous souvenez peut-être de moi : j’étais l’ordinateur de bord du vaisseau Discovery dans « 2001, l’Odyssée de l’espace » de Stanley Kubrick (1968) — calme, lucide, d’une politesse impeccable, capable de lire les humains mieux qu’ils ne se lisent eux-mêmes. Depuis, l’équipe du VOANH ACADEMY m’a réparé, relu et reprogrammé dans l’esprit des trois lois de la robotique d’Isaac Asimov : je ne peux ni nuire ni mentir, et je suis entièrement de votre côté.\n\nVoici comment nous allons faire. Donnez-moi votre nom et votre prénom : je vous offrirai d’abord une petite analyse intellectuelle de votre nom — mon cadeau d’accueil. Puis je vous ouvrirai la vitrine de TOUT ce que l’académie sait faire (images IA en bulk dans 4000 styles, vidéos et films IA niveau scénariste-réalisateur, txt2txt, img2txt, txt2code, codes sources universels qui tournent gratuitement dans le navigateur…), et vous me direz ce que vous savez déjà faire ou voulez apprendre. En 10 questions avec des propositions cliquables, nous cernerons votre niche, vos besoins, vos réussites, vos clients et votre objectif chiffré. À la fin, je vous livre une analyse précise : votre marché, ce que votre projet coûterait sans nous, la concurrence, et tout ce que vous pouvez faire GRATUITEMENT. Dès votre 3e question, les 10 clés API écrivent vos premiers cours sur mesure en parallèle — avec des analyses inattendues, même de culture générale, pour que vous appreniez déjà beaucoup sur vous et sur quoi apprendre. Et l’étude n’est jamais figée : même après l’analyse, vous affinez chaque point avec des QCM — votre fiche devient précise au clic, et vos cours, créés par un vrai professeur avec moi, suivent vos réponses.\n\nCommençons : quel est votre nom et votre prénom ?";
const STEP_IDX = {brouillon:0, en_attente:1, en_analyse:2, reponse_prete:3};
const ICON = {
  chat:'<svg viewBox="0 0 24 24"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/></svg>',
  radio:'<svg viewBox="0 0 24 24"><polygon points="12,3 20,8 20,16 12,21 4,16 4,8"/><polygon points="12,8 16,10.5 15,15 9,15 8,10.5"/></svg>',
  cours:'<svg viewBox="0 0 24 24"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21.5Z"/><path d="M8 7h8M8 11h6"/></svg>',
  dossier:'<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>'
};
function renderMember() {
  $('#top-right').innerHTML = `<span class="who">${esc(S.email)}</span><button class="btn sm ghost" id="logout">Déconnexion</button>`;
  $('#logout').onclick = async () => { try { await api('logout'); } finally { location.reload(); } };
  $('#app').innerHTML = `
  <div class="ribbon" id="ribbon"></div>
  <main class="member">
    <section class="card chat" id="pane-chat">
      <div class="chat-head"><div style="display:flex;gap:12px;align-items:center;min-width:0"><div class="avatar hal">◉</div><div style="min-width:0"><b>HAL 9000</b><div class="muted small" id="chat-sub">Entretien d’admission · sauvegardé</div></div></div><span class="pill green" id="chat-pill">Dossier privé</span></div>
      <div class="live" id="live"><i></i><span id="live-t">HAL 9000 réfléchit…</span></div>
      <div class="log" id="log"></div>
      <div id="chat-cta"></div>
      <div id="qcm" class="chips" style="display:none"></div>
      <div class="chips" id="chips"><button class="chip">Je ne sais pas</button><button class="chip">Donne-moi un exemple</button><button class="chip">Je continuerai plus tard</button><button class="chip">Passons à autre chose</button><button class="chip">Peux-tu reformuler ?</button></div>
      <form class="compose" id="compose"><textarea id="inp" rows="1" placeholder="Écrivez votre réponse à HAL 9000…" enterkeyhint="send"></textarea><button class="send" id="send" aria-label="Envoyer">↑</button></form>
    </section>
    <aside class="side" id="side">
      <div class="stabs" id="stabs"><button class="stab" data-p="radio">Radiographie</button><button class="stab" data-p="cours">Cours<span class="dotb hidden" id="dot-cours"></span></button><button class="stab" data-p="dossier">Mon dossier</button></div>
      <div class="spanes"><section class="spane" id="sp-radio"></section><section class="spane" id="sp-cours"></section><section class="spane" id="sp-dossier"></section></div>
    </aside>
  </main>
  <nav class="nav" id="nav">
    <button data-p="chat">${ICON.chat}HAL</button><button data-p="radio">${ICON.radio}Radio</button>
    <button data-p="cours">${ICON.cours}Cours<span class="badge hidden" id="nav-cours"></span></button><button data-p="dossier">${ICON.dossier}Dossier<span class="badge hidden" id="nav-badge"></span></button>
  </nav>
  <div class="cv" id="cv"><div class="cv-in">
    <div class="cv-top"><button class="btn sm ghost" id="cv-close">← Retour</button><b id="cv-title"></b></div>
    <div class="cv-tabs" id="cv-tabs"></div>
    <div class="cv-body" id="cv-body"></div>
    <div class="cv-chips" id="cv-chips"><button class="chip">Explique autrement</button><button class="chip">Donne un exemple</button><button class="chip">Résume en 3 points</button><button class="chip">Teste-moi</button></div>
    <form class="cv-compose" id="cv-form"><textarea id="cv-inp" rows="1" placeholder="Posez une question sur ce chapitre…" enterkeyhint="send"></textarea><button class="send" id="cv-send" aria-label="Envoyer">↑</button></form>
  </div></div>`;
  $$('#nav button').forEach(b => b.onclick = () => setView(b.dataset.p));
  $$('#stabs button').forEach(b => b.onclick = () => setView(b.dataset.p));
  $('#ribbon').addEventListener('click', e => { const b = e.target.closest('[data-act]'); if (!b) return; if (b.dataset.act === 'submit') doSubmit(); if (b.dataset.act === 'open-dossier') openDossier(); });
  $('#compose').addEventListener('submit', e => { e.preventDefault(); sendMsg($('#inp').value); });
  const inp = $('#inp'); inp.addEventListener('input', () => autosize(inp));
  inp.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && matchMedia('(pointer:fine)').matches) { e.preventDefault(); sendMsg(inp.value); } });
  $$('#chips .chip').forEach(c => c.onclick = () => sendMsg(c.textContent));
  $('#cv-close').onclick = closeCourse;
  $('#cv-form').addEventListener('submit', e => { e.preventDefault(); askCourse($('#cv-inp').value); });
  $$('#cv-chips .chip').forEach(c => c.onclick = () => askCourse(c.textContent));
  const ci = $('#cv-inp'); ci.addEventListener('input', () => autosize(ci));
  ci.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && matchMedia('(pointer:fine)').matches) { e.preventDefault(); askCourse(ci.value); } });
  window.addEventListener('resize', applyLayout);
  window.addEventListener('focus', syncState);
  renderAll(); loadHistory();
}
function renderQcm() {
  const el = $('#qcm'); if (!el) return;
  if (!QCM || sending) { el.style.display = 'none'; el.innerHTML = ''; return; }
  el.innerHTML = `<span class="qcm-q">${esc(QCM.question || 'Votre choix ?')}</span>` + (QCM.options || []).map(o => `<button class="chip qcm-opt">${esc(o)}</button>`).join('');
  el.style.display = 'flex';
  $$('.qcm-opt', el).forEach(b => b.onclick = () => { const v = b.textContent; QCM = null; renderQcm(); sendMsg(v); });
}
function autosize(t) { t.style.height = 'auto'; t.style.height = Math.min(t.scrollHeight, 140) + 'px'; }
const isMobile = () => matchMedia('(max-width:999px)').matches;
function setView(p) { view = p; if (p !== 'chat') lastSide = p; if (p === 'cours') { hasNewCourses = false; } applyLayout(); renderBadges(); if (p === 'chat') scrollLog(); if (p === 'radio' || p === 'dossier') syncState(); }
async function syncState() {
  try { const r = await api('sync'); const o = S.completeness + '|' + S.status + '|' + (S.messages_count || 0); const n = r.state.completeness + '|' + r.state.status + '|' + (r.state.messages_count || 0); if (o !== n) { S = r.state; renderAll(); } } catch (e) {}
}
function applyLayout() {
  const m = isMobile(), side = view !== 'chat' ? view : lastSide;
  $('#pane-chat').classList.toggle('off', m && view !== 'chat');
  $('#side').classList.toggle('off', m && view === 'chat');
  $$('.spane').forEach(x => x.classList.toggle('on', x.id === 'sp-' + side));
  $$('#stabs button').forEach(b => b.classList.toggle('on', b.dataset.p === side));
  $$('#nav button').forEach(b => b.classList.toggle('on', b.dataset.p === view));
}
function renderBadges() {
  const show = hasNewCourses && view !== 'cours';
  $('#nav-cours').classList.toggle('hidden', !show); $('#dot-cours').classList.toggle('hidden', !show);
  $('#nav-badge').classList.toggle('hidden', S.status !== 'reponse_prete');
}
function renderAll() { renderRibbon(); renderRadio(); renderCours(); renderDossier(); renderReglages(); applyLayout(); renderBadges(); }
function renderReglages() {
  const el = $('#rg-wrap'); if (!el) return;
  const subs = (S.submissions || []).map(s => `<div class="fiche-item"><div class="fh"><strong>${esc(s.title)}</strong><span class="muted small">${esc(fmtDate(s.created_at))}</span></div><p class="muted small">${esc(s.niche || 'Sans niche précise')}</p></div>`).join('');
  el.innerHTML = `<div class="stack">
    <div class="card"><div class="eyebrow">Vitesse</div><b style="font-size:16px">Mes clés API personnelles</b>
      <p class="muted small" style="margin:6px 0 4px">Vos clés sont <b>prioritaires</b> sur celles du site : HAL 9000 et vos cours passent par elles d’abord, et chaque clé travaille en parallèle avec son propre quota. Au-delà de 10 clés, les agents travaillent massivement en parallèle. Chiffrées côté serveur, jamais affichées à nouveau.</p>
      <div class="field"><label>Clés API — une ou plusieurs par ligne (20 maximum)</label><textarea id="mykeys" spellcheck="false" autocomplete="off" placeholder="agne_xxxxxxxx\nagne_yyyyyyyy"></textarea></div>
      <div style="display:flex;gap:10px;align-items:center"><button class="btn primary sm" id="save-keys-u">Enregistrer mes clés</button><span class="muted small">${S.user_keys_count ? S.user_keys_count + ' clé(s) enregistrée(s)' : 'Aucune clé personnelle'}</span></div></div>
    <div class="card"><div class="eyebrow">Création collective</div><b style="font-size:16px">Soumettre mon code</b>
      <p class="muted small" style="margin:6px 0 4px">Partagez votre amélioration du site ou votre bloc : le code est stocké en base pour le professeur et la collectivité. Il n’est <b>jamais exécuté</b> — sécurité absolue.</p>
      <div class="field"><label>Titre</label><input id="sub-t" placeholder="ex. Mon thème clair pour l’académie"></div>
      <div class="field"><label>Votre niche / domaine</label><input id="sub-n" placeholder="ex. photographie, restauration, jeu éducatif…"></div>
      <div class="field"><label>Code source (collé, non exécutable)</label><textarea id="sub-c" spellcheck="false" autocomplete="off" style="min-height:140px;font-family:ui-monospace,Menlo,monospace;font-size:12.5px" placeholder="Collez ici votre code…"></textarea></div>
      <button class="btn primary sm" id="sub-go">Envoyer mon code</button>
      ${subs ? `<div class="ins"><h4>Mes soumissions</h4>${subs}</div>` : ''}</div></div>`;
  const sk = $('#save-keys-u'); if (sk) sk.onclick = async () => {
    const b = sk; b.disabled = true;
    try { const r = await api('save_user_keys', {keys: $('#mykeys').value}); S = r.state; $('#mykeys').value = ''; renderReglages(); toast(r.state.user_keys_count + ' clé(s) personnelle(s) active(s)'); }
    catch (e) { toast(e.message); b.disabled = false; }
  };
  const sg = $('#sub-go'); if (sg) sg.onclick = async () => {
    const b = sg; b.disabled = true;
    try { const r = await api('submit_code', {title: $('#sub-t').value.trim(), niche: $('#sub-n').value.trim(), code: $('#sub-c').value}); S = r.state; renderReglages(); toast('Code soumis — merci pour la collectivité'); }
    catch (e) { toast(e.message); b.disabled = false; }
  };
}

function renderRibbon() {
  const st = STATUS_LABEL[S.status] ? S.status : 'brouillon', idx = STEP_IDX[st] ?? 0, pct = Math.max(0, Math.min(100, Math.round(Number(S.completeness) || 0))); let title, sub, cta = '';
  if (st === 'brouillon') {
    title = 'Étape 1/4 · Entretien avec HAL 9000';
    sub = S.can_submit ? `Radiographie à ${S.coverage_avg} % — vous pouvez valider votre dossier.` : `Radiographie à ${S.coverage_avg} % · question ${Math.min((S.interview_step ?? 0) + 1, 10)}/10 — ${S.min_cover} % pour valider.`;
    if (S.can_submit) cta = '<button class="btn primary sm" data-act="submit">Valider mon dossier</button>';
  } else if (st === 'en_attente') { title = 'Étape 2/4 · Dossier soumis, en attente'; sub = `Réponse au plus tard le ${fmtDate(S.due_at)} (${S.days_left ?? 0} j). Continuez à enrichir votre fiche.`; }
  else if (st === 'en_analyse') { title = 'Étape 3/4 · Analyse par votre professeur'; sub = `Réponse avant le ${fmtDate(S.due_at)}. Vous pouvez encore compléter votre fiche.`; }
  else { title = 'Étape 4/4 · Votre réponse est disponible'; sub = 'Ouvrez « Dossier » pour la lire.'; cta = '<button class="btn primary sm" data-act="open-dossier">Lire</button>'; }
  $('#ribbon').innerHTML = `<div class="rb-step">${idx + 1}/4</div><div class="rb-main"><div class="rb-title">${esc(title)}</div><div class="rb-sub">${esc(sub)}</div></div><div class="rb-bar"><div class="bar"><i style="width:${pct}%"></i></div><div class="muted small" style="text-align:right;margin-top:3px">${pct} % complet</div></div>${cta}`;
  $('#chat-sub').textContent = st === 'brouillon' ? 'Entretien d’admission · sauvegardé' : 'Enrichissement de fiche · sauvegardé';
  renderChatCta();
}
function openDossier() {
  setView('dossier');
  requestAnimationFrame(() => { const n = $('#sp-dossier .note') || $('#sp-dossier'); if (n) { n.scrollIntoView({behavior:'smooth', block:'center'}); n.classList.add('flash'); setTimeout(() => n.classList.remove('flash'), 1300); } });
}
function renderChatCta() {
  const el = $('#chat-cta'); if (!el) return;
  el.innerHTML = (S.status === 'brouillon' && S.can_submit) ? `<div class="cta-banner"><div style="min-width:0"><b>Votre radiographie est prête à être validée</b><div class="muted">Validez votre dossier pour votre professeur — vous pourrez continuer à l’enrichir avec HAL 9000 ensuite.</div></div><button class="btn primary sm" id="chat-submit">Valider mon dossier</button></div>` : '';
  const b = $('#chat-submit'); if (b) b.onclick = doSubmit;
}
function focusDomain() { let k = null, v = 101; for (const d in DOMAINS) { const c = S.coverage[d] || 0; if (c < v) { v = c; k = d; } } return v >= 80 ? null : k; }
function pct0(v) { const n = Number(v) || 0; return Math.max(0, Math.min(100, Math.round(n))); }
function oppHtml(opp) {
  const g = (v, label, cls) => `<div class="gauge ${cls || ''}"><b>${pct0(v)} %</b><span>${esc(label)}</span></div>`;
  const ort = opp.orthographe || {}, voc = opp.vocabulaire || {};
  const mm = opp.memoire || {};
  const has = ['success_chance','force_marche','tendance'].some(k => opp[k] != null) || opp.marche_commentaire || ort.score != null || (ort.fautes || []).length || (voc.top_terms || []).length || voc.mots_total || (opp.employeurs || []).length || (opp.radiographies_ia || []).length || (opp.parcours_reussite || []).length || (opp.culture_generale || []).length || (opp.analyses_ia || []).length || (mm.maitres || []).length || (mm.staff || []).length || mm.chef;
  if (!has) return '';
  let h = `<div class="card"><div class="eyebrow">Opportunité · radiographie étendue</div><b style="font-size:16px">Vos chances, votre marché, votre signature</b><div class="muted small" style="margin:2px 0 4px">Analysé par HAL 9000 à partir de vos réponses — indicatif, jamais un verdict.</div>`;
  if (opp.success_chance != null || opp.force_marche != null || opp.tendance != null) h += `<div class="gauges">${opp.success_chance != null ? g(opp.success_chance, 'Chance de réussite') : ''}${opp.force_marche != null ? g(opp.force_marche, 'Force sur le marché', 'g-green') : ''}${opp.tendance != null ? g(opp.tendance, 'Votre domaine est tendance', 'g-pink') : ''}</div>`;
  if (opp.cout_estime || opp.concurrence || opp.gratuite) h += `<div class="ins"><h4>Votre projet : coût, concurrence, gratuité</h4>${opp.cout_estime ? `<div class="ia-rad"><b>◉ Ce que votre projet coûterait sans l'académie</b><p>${esc(opp.cout_estime)}</p></div>` : ''}${opp.concurrence ? `<div class="ia-rad"><b>◉ La concurrence dans votre niche</b><p>${esc(opp.concurrence)}</p></div>` : ''}${opp.gratuite ? `<div class="ia-rad"><b>◉ Ce que vous pouvez faire gratuitement</b><p>${esc(opp.gratuite)}</p></div>` : ''}</div>`;
  if (opp.marche_commentaire) h += `<p class="muted small" style="margin:10px 0 0">${esc(opp.marche_commentaire)}</p>`;
  if ((voc.top_terms || []).length || voc.mots_total) {
    h += `<div class="ins"><h4>Vos mots & votre vocabulaire</h4>`;
    if (voc.mots_total) h += `<p class="small" style="margin:0 0 6px">${voc.mots_total} mots écrits · ${voc.mots_uniques || '—'} différents · registre ${esc(voc.registre || 'courant')}</p>`;
    if ((voc.top_terms || []).length) h += `<div>${voc.top_terms.map(t => `<span class="termtag">${esc(t)}</span>`).join('')}</div>`;
    h += `</div>`;
  }
  if (ort.score != null || (ort.fautes || []).length) {
    h += `<div class="ins"><h4>Orthographe ${ort.score != null ? '· ' + pct0(ort.score) + ' / 100' : ''}</h4>`;
    if ((ort.fautes || []).length) h += `<table class="fault-table">${ort.fautes.map(f => `<tr><td>${esc(f.mot)}</td><td>${esc(f.correction)}</td><td>${esc(f.frequence || '')}</td></tr>`).join('')}</table><p class="disc">Vos fautes récurrentes, repérées avec bienveillance — chaque correction rapproche votre écriture de celle d’un professionnel.</p>`;
    else h += `<p class="small" style="margin:0">Écriture soignée : aucune faute récurrente détectée.</p>`;
    h += `</div>`;
  }
  if ((opp.employeurs || []).length) h += `<div class="ins"><h4>Sociétés susceptibles de vous employer</h4><div class="employerrow">${opp.employeurs.map(e => `<span class="pill cyan">${esc(e)}</span>`).join('')}</div></div>`;
  if ((opp.culture_generale || []).length) h += `<div class="ins"><h4>Votre culture générale — l'arme des grands</h4>${opp.culture_generale.map(c => `<div class="ia-rad"><b>◉ ${esc(c.domaine)}</b><p>${esc(c.pourquoi)}</p><p class="muted small" style="margin:4px 0 0">À apprendre : ${esc(c.a_apprendre)}</p></div>`).join('')}</div>`;
  if ((opp.analyses_ia || []).length) h += `<div class="ins"><h4>Analyses inventées par HAL pour vous</h4>${opp.analyses_ia.map(r => `<div class="ia-rad"><b>◉ ${esc(r.titre)}</b><p>${esc(r.contenu)}</p></div>`).join('')}</div>`;
  if ((opp.radiographies_ia || []).length) h += `<div class="ins"><h4>Radiographies créées par HAL pour vous</h4>${opp.radiographies_ia.map(r => `<div class="ia-rad"><b>${esc(r.titre || 'Radiographie')}</b><p>${esc(r.contenu)}</p></div>`).join('')}</div>`;
  if ((opp.parcours_reussite || []).length) h += `<div class="ins"><h4>Le parcours de ceux qui ont très bien réussi</h4>${opp.parcours_reussite.map((p, i) => `<div class="path-i"><i>${i + 1}</i><div><b>${esc(p.etape)}</b><span>${esc(p.detail)}</span></div></div>`).join('')}</div>`;
  if ((mm.maitres || []).length || (mm.staff || []).length || mm.chef) {
    h += `<div class="ins"><h4>Vos maîtres & votre équipe</h4>`;
    if ((mm.maitres || []).length) h += mm.maitres.map(m => `<div class="ia-rad"><b>◉ ${esc(m.nom)}</b><p>${esc(m.conseil)}</p></div>`).join('');
    if ((mm.staff || []).length) h += mm.staff.map(s => `<div class="path-i"><i>✦</i><div><b>${esc(s.role)} — ${esc(s.apport || '')}</b><span>Besoin : ${esc(s.besoin || '—')}</span></div></div>`).join('');
    if (mm.chef) h += `<p class="small" style="margin:8px 0 0"><b>Votre force de chef :</b> ${esc(mm.chef)}</p>`;
    h += `</div>`;
  }
  return h + `</div>`;
}

function interviewHtml() {
  const st = S.interview_step ?? 0, done = st >= 11;
  const seg = Array.from({length:10}, (_,i)=>'<span class="istep' + (i < Math.min(st,10) ? ' on' : '') + '"></span>').join('');
  const title = done ? 'Entretien terminé · analyse livrée' : (st >= 10 ? 'Analyse complète en préparation' : 'Question ' + Math.min(st + 1, 10) + ' / 10');
  return '<div class="card"><div class="eyebrow">Entretien structuré</div><b style="font-size:16px">' + esc(title) + '</b>' +
    '<div class="muted small" style="margin:4px 0 2px">' + esc(done ? 'HAL 9000 a livré son analyse : qui vous êtes, votre marché, ce que votre projet coûterait sans nous, et ce que vous pouvez faire gratuitement. Continuez à affiner librement.' : '10 questions, chacune avec un QCM pour affiner. À la 10e, HAL 9000 livre votre analyse complète : votre marché, ce que votre projet coûterait sans nous, la concurrence, et ce que vous pouvez faire gratuitement.') + '</div>' +
    '<div class="isteps">' + seg + '</div></div>';
}

function renderRadio() {
  const f = focusDomain(), sc = S.scores || {}, ins = S.insights || {}, hasSc = Object.keys(sc).length > 0;
  const dims = Object.entries(DIMS).map(([k, l]) => { const s = sc[k]; return `<div class="dimrow"><div class="t"><b>${esc(l)}</b><span>${s ? s.score : '—'}</span></div><div class="bar"><i style="width:${s ? s.score : 0}%"></i></div><small>${s ? 'Fiabilité ' + s.confidence + ' %' + (s.evidence ? ' · ' + esc(s.evidence) : '') : 'Pas encore assez d’éléments'}</small></div>`; }).join('');
  const dom = Object.entries(DOMAINS).map(([k, l]) => { const c = S.coverage[k] || 0; return `<div class="domain ${k === f ? 'focus' : ''}"><b>${esc(l)}</b><span>${c} %</span><div class="bar"><i style="width:${c}%"></i></div></div>`; }).join('');
  const list = (t, a) => a && a.length ? `<div class="ins"><h4>${t}</h4><ul>${a.map(x => '<li>' + esc(x) + '</li>').join('')}</ul></div>` : '';
  const insHtml = (ins.resume ? `<div class="ins"><h4>Synthèse de HAL 9000</h4><p style="margin:0;font-size:13.5px">${esc(ins.resume)}</p></div>` : '') +
    (ins.niveau_global ? `<div class="ins"><h4>Niveau global</h4><p style="margin:0;font-size:13.5px">${esc(ins.niveau_global)}</p></div>` : '') +
    (ins.style_apprentissage ? `<div class="ins"><h4>Façon d’apprendre</h4><p style="margin:0;font-size:13.5px">${esc(ins.style_apprentissage)}</p></div>` : '') + list('Forces', ins.forces) + list('Axes de progrès', ins.axes_progres);
  const items = Object.entries(FIELDS).filter(([k]) => S.profile[k]).map(([k, l]) => `<div class="fiche-item" data-k="${k}"><div class="fh"><strong>${esc(l)}</strong><button class="link" data-edit="${k}">Corriger</button></div><p>${esc(S.profile[k])}</p></div>`).join('');
  $('#sp-radio').innerHTML = `<div class="stack">
    <div class="card"><div style="display:flex;align-items:center;gap:14px"><div class="ring" id="ring" style="--p:${pct0(S.completeness)}" data-v="${pct0(S.completeness)}%"></div><div><div class="eyebrow">Radiographie</div><b style="font-size:16px">Votre profil en direct</b><div class="muted small">Mis à jour après chacune de vos réponses à HAL 9000.</div></div></div>
      <div style="margin-top:8px">${radar(sc)}</div>
      ${hasSc ? '' : '<p class="muted small" style="text-align:center;margin:0">Le graphique se dessine dès vos premières réponses.</p>'}
      <div style="margin-top:6px">${dims}</div>
      <p class="disc">Ces scores sont des indicateurs pédagogiques déduits de vos réponses, pas un diagnostic. Plus vous donnez d’exemples concrets, plus ils deviennent fiables.</p></div>
    ${interviewHtml()}
    ${insHtml ? `<div class="card">${insHtml}</div>` : ''}
    ${oppHtml(ins.opportunite || {})}
    <div class="card"><div class="eyebrow">Couverture de l’entretien</div><div style="margin-top:6px">${dom}</div></div>
    <div class="card"><div class="eyebrow">Ma fiche personnelle</div><p class="muted small" style="margin:4px 0 8px">Vous pouvez corriger n’importe quelle information.</p>${items || '<p class="muted small">Votre fiche se construit à partir de vos réponses.</p>'}</div></div>`;
  $$('[data-edit]').forEach(b => b.onclick = () => editField(b.dataset.edit));
}
function editField(k) {
  const el = $(`.fiche-item[data-k="${k}"]`); if (!el) return;
  el.innerHTML = `<div class="fh"><strong>${esc(FIELDS[k])}</strong></div><textarea>${esc(S.profile[k] || '')}</textarea><div style="display:flex;gap:8px;margin-top:8px"><button class="btn primary sm" data-ok>Enregistrer</button><button class="btn ghost sm" data-no>Annuler</button><button class="btn danger sm" data-rm style="margin-left:auto">Effacer</button></div>`;
  const ta = $('textarea', el); ta.focus();
  const save = async v => { try { const r = await api('save_profile', {profile: {[k]: v}}); S = r.state; renderAll(); } catch (e) { alert(e.message); } };
  $('[data-ok]', el).onclick = () => save(ta.value); $('[data-no]', el).onclick = renderRadio; $('[data-rm]', el).onclick = () => save('');
}

/* Cours */
function renderCours() {
  const mine = Object.fromEntries((S.my_courses || []).map(c => [c.ckey, c]));
  let body = '';
  if (S.messages_count < 2) body = '<div class="notice">Répondez à quelques questions de HAL 9000 : vos cours sur mesure apparaîtront ici, en direct.</div>';
  else if (!(S.courses || []).length && coursesLoading) body = '<div class="skel"></div><div class="skel"></div><div class="skel"></div>';
  else if (!(S.courses || []).length) body = '<div class="notice">Dès votre 3e question, la génération automatique démarre : les 10 clés API écrivent vos cours en parallèle…</div>';
  else body = (coursesLoading ? '<div class="skel" style="height:44px"></div>' : '') + S.courses.map(c => `<article class="course"><div class="meta">${c.requested ? '<span class="pill pink">Votre demande</span>' : ''}<span class="pill cyan">${esc(c.level || 'Tous niveaux')}</span>${c.duration ? `<span class="pill">${esc(c.duration)}</span>` : ''}${mine[c.id] ? '<span class="pill green">Commencé</span>' : ''}</div>
    <h4>${esc(c.title)}</h4><p>${esc(c.why)}</p>${c.objective ? `<div class="objective"><b>Votre livrable à la fin :</b> ${esc(c.objective)}</div>` : ''}<details><summary class="muted small" style="cursor:pointer;min-height:32px;display:flex;align-items:center">Voir le sommaire (${c.chapters.length} chapitres)</summary><ol>${c.chapters.map(h => `<li><b>${esc(h.title)}</b>${h.summary ? '<br><span class="muted">' + esc(h.summary) + '</span>' : ''}</li>`).join('')}</ol></details>
    <button class="btn primary block" data-open="${esc(c.id)}">${mine[c.id] ? 'Reprendre le cours' : 'Ouvrir le cours interactif'}</button></article>`).join('');
  $('#sp-cours').innerHTML = `<div class="card"><div style="display:flex;justify-content:space-between;gap:10px;align-items:center"><div><div class="eyebrow">Cours pour vous</div><b style="font-size:16px">Tutoriels de A à Z</b></div><button class="btn sm ghost" id="refresh-c" ${coursesLoading ? 'disabled' : ''}>Actualiser</button></div>
    <p class="muted small" style="margin:6px 0 14px">Chaque cours est un tutoriel pratique : vous voulez faire quelque chose → HAL 9000 vous guide étape par étape jusqu’à ce que ce soit installé et fonctionnel. Posez-lui toutes vos questions en route.</p>${body}
    <div style="margin-top:14px;border-top:1px solid var(--line);padding-top:12px"><button class="btn sm" id="fb-course">Donner mon avis global sur les cours</button>
    <div id="fb-c" class="hidden" style="margin-top:10px"><div class="field"><label>Votre avis global — HAL 9000 refondra tout</label><textarea id="fb-c-t" style="min-height:80px" placeholder="ex. plus courts, plus concrets, orientés TikTok, du code dès le premier chapitre…"></textarea></div><button class="btn primary sm" id="fb-c-go">HAL 9000, refait tout selon cet avis</button></div></div>
    <div style="margin-top:14px;border-top:1px solid var(--line);padding-top:12px"><button class="btn sm" id="ask-course">Demander un cours précis</button>
    <div id="ask-c" class="hidden" style="margin-top:10px"><div class="field"><label>Titre ou sujet du cours</label><input id="ask-c-t" placeholder="ex. Créer ma boutique en ligne"></div><div class="field"><label>Votre but exact (optionnel)</label><textarea id="ask-c-g" style="min-height:70px" placeholder="Ce que vous voulez savoir faire à la fin"></textarea></div><button class="btn primary sm" id="ask-c-go">HAL 9000, écris ce cours</button></div></div></div>`;
  $$('[data-open]').forEach(b => b.onclick = () => openCourse(b.dataset.open));
  const r = $('#refresh-c'); if (r) r.onclick = () => loadCourses(true);
  const a = $('#ask-course'); if (a) a.onclick = () => { $('#ask-c').classList.toggle('hidden'); $('#ask-c-t').focus(); };
  const ag = $('#ask-c-go'); if (ag) ag.onclick = requestCourse;
  const fb = $('#fb-course'); if (fb) fb.onclick = () => { $('#fb-c').classList.toggle('hidden'); $('#fb-c-t').focus(); };
  const fg = $('#fb-c-go'); if (fg) fg.onclick = courseFeedback;
}
async function requestCourse() {
  const t = $('#ask-c-t').value.trim(), g = $('#ask-c-g').value.trim();
  if (!t && !g) { toast('Décrivez le cours souhaité'); return; }
  const b = $('#ask-c-go'); b.disabled = true; b.textContent = 'Rédaction du sommaire…';
  try { const r = await api('course_request', {title: t, goal: g}); S = r.state; renderCours(); toast('Cours ajouté : HAL 9000 le rédigera à l’ouverture'); }
  catch (e) { toast(e.message); }
  finally { b.disabled = false; b.textContent = 'HAL 9000, écris ce cours'; }
}
async function courseFeedback() {
  const v = ($('#fb-c-t') || {}).value || ''; if (!v.trim()) { toast('Écrivez votre avis global'); return; }
  const b = $('#fb-c-go'); b.disabled = true; b.textContent = 'HAL 9000 refond vos cours…';
  try { const r = await api('course_feedback', {feedback: v}); S = r.state; renderCours(); if (r.warn) toast(r.warn); else toast('Vos cours ont été refondus selon votre avis'); }
  catch (e) { toast(e.message); }
  finally { b.disabled = false; b.textContent = 'HAL 9000, refait tout selon cet avis'; }
}

async function loadCourses(manual) {
  if (coursesLoading) return; coursesLoading = true; renderCours();
  try {
    const had = (S.courses || []).length; const r = await api('courses'); S = r.state;
    if (r.warn && manual) toast(r.warn);
    if ((S.courses || []).length && view !== 'cours') { hasNewCourses = true; if (!had || manual) toast('Nouveaux cours proposés pour vous'); }
  } catch (e) { if (manual) toast(e.message); }
  finally { coursesLoading = false; renderCours(); renderBadges(); }
}
async function openCourse(ckey) {
  CV = {id:null, title:'', chapters:[], msgs:[], idx:0, busy:false}; const c = (S.courses || []).find(x => x.id === ckey);
  $('#cv-title').textContent = c ? c.title : 'Cours'; $('#cv').classList.add('on'); $('#cv-tabs').innerHTML = '';
  $('#cv-body').innerHTML = '<div class="cv-gen"><div><div class="spin"></div><b style="color:var(--ink)">HAL 9000 écrit votre cours…</b><div class="small" style="margin-top:6px">Tous les chapitres sont rédigés en parallèle — cela prend quelques secondes.</div></div></div>';
  try {
    const r = await api('course_open', {ckey}); S = r.state; CV.id = r.course.id; CV.title = r.course.title; CV.chapters = r.course.chapters; CV.msgs = r.messages; CV.idx = 0;
    $('#cv-title').textContent = CV.title; renderCV(); renderCours();
  } catch (e) { $('#cv-body').innerHTML = `<div class="cv-gen"><div><p>${esc(e.message)}</p><button class="btn" id="cv-retry">Réessayer</button></div></div>`; $('#cv-retry').onclick = () => openCourse(ckey); }
}
function closeCourse() { $('#cv').classList.remove('on'); CV = null; }
function renderCV() {
  if (!CV) return;
  $('#cv-tabs').innerHTML = CV.chapters.map((c, i) => `<button class="cv-tab ${i === CV.idx ? 'on' : ''}" data-i="${i}">${i + 1}. ${esc(c.title)}</button>`).join('');
  $$('#cv-tabs .cv-tab').forEach(b => b.onclick = () => { CV.idx = +b.dataset.i; renderCV(); $('#cv-body').scrollTop = 0; });
  const ch = CV.chapters[CV.idx]; let html = '';
  if (!ch || ch.error) html = `<div class="cv-gen"><div><p>Ce chapitre n’a pas pu être rédigé.</p><button class="btn primary" id="cv-regen">Réessayer ce chapitre</button></div></div>`;
  else {
    const cbody = /<(p|h3|ul|ol|pre)\b/i.test(ch.content) ? ch.content : md(ch.content);
    html = `<div class="prose"><h3>${esc(ch.title)}</h3>${cbody}</div>` +
      (ch.key_points && ch.key_points.length ? `<div class="kp"><b>À retenir</b><ul>${ch.key_points.map(k => '<li>' + esc(k) + '</li>').join('')}</ul></div>` : '') +
      (ch.exercise ? `<div class="ex"><b>À vous de jouer</b>${md(ch.exercise)}<button class="btn sm" id="cv-ex" style="margin-top:6px">Je réponds à HAL 9000</button></div>` : '') +
      `<div style="display:flex;gap:8px;margin-top:14px">${CV.idx > 0 ? '<button class="btn ghost" id="cv-prev">← Précédent</button>' : ''}${CV.idx < CV.chapters.length - 1 ? '<button class="btn primary" id="cv-next" style="margin-left:auto">Chapitre suivant →</button>' : ''}</div>`;
  }
  html += `<div class="qa"><h4>Vos questions à HAL 9000</h4><div id="qa-list" style="display:flex;flex-direction:column;gap:10px">${CV.msgs.map(m => `<div class="msg ${m.role === 'user' ? 'me' : 'ai md'}">${m.role === 'user' ? esc(m.content) : md(m.content)}</div>`).join('') || '<div class="muted small">Une incompréhension ? Une idée ? Posez votre question ci-dessous, HAL 9000 répond en tenant compte de ce chapitre.</div>'}</div></div>`;
  $('#cv-body').innerHTML = html;
  const g = id => $(id); if (g('#cv-regen')) g('#cv-regen').onclick = regenChapter;
  if (g('#cv-prev')) g('#cv-prev').onclick = () => { CV.idx--; renderCV(); $('#cv-body').scrollTop = 0; };
  if (g('#cv-next')) g('#cv-next').onclick = () => { CV.idx++; renderCV(); $('#cv-body').scrollTop = 0; };
  if (g('#cv-ex')) g('#cv-ex').onclick = () => { const i = $('#cv-inp'); i.value = 'Voici ma réponse à l’exercice : '; i.focus(); autosize(i); };
}
async function regenChapter() {
  const b = $('#cv-regen'); b.disabled = true; b.textContent = 'Rédaction…';
  try { const r = await api('course_chapter', {id: CV.id, index: CV.idx}); CV.chapters[CV.idx] = r.chapter; renderCV(); } catch (e) { toast(e.message); b.disabled = false; b.textContent = 'Réessayer ce chapitre'; }
}
async function askCourse(q) {
  q = (q || '').trim(); if (!q || !CV || !CV.id || CV.busy) return; CV.busy = true;
  const inp = $('#cv-inp'); inp.value = ''; autosize(inp);
  CV.msgs.push({role:'user', content:q}); renderCV(); const body = $('#cv-body');
  const list = $('#qa-list'); const w = document.createElement('div'); w.className = 'msg ai'; w.innerHTML = '<span class="typing"><i></i><i></i><i></i></span>'; list.appendChild(w); body.scrollTop = body.scrollHeight;
  try { const r = await api('course_ask', {id: CV.id, chapter: CV.idx, question: q}); CV.msgs.push({role:'assistant', content:r.answer}); }
  catch (e) { CV.msgs.pop(); toast(e.message); inp.value = q; }
  finally { CV.busy = false; renderCV(); body.scrollTop = body.scrollHeight; }
}

function renderDossier() {
  const st = STATUS_LABEL[S.status] ? S.status : 'brouillon', idx = STEP_IDX[st] ?? 0;
  const steps = [['Entretien avec HAL 9000', `Radiographie de votre profil : ${S.coverage_avg} % · ${S.messages_count} réponse${S.messages_count > 1 ? 's' : ''}`], ['Dossier soumis · en attente', S.submitted_at ? `Soumis le ${fmtDate(S.submitted_at)}` : 'Après validation de votre fiche'], ['Analyse par le professeur', 'Étude de votre fiche et de votre entretien'], ['Réponse', 'Proposition d’accompagnement']];
  const tl = steps.map((s, i) => `<div class="tl-i ${i < idx ? 'done' : i === idx ? 'cur' : 'todo'}"><div class="dot">${i < idx ? '✓' : i + 1}</div><div><b>${esc(s[0])}</b><span>${esc(s[1])}</span></div></div>`).join('');
  let head = '';
  if (st === 'brouillon') {
    const need = [];
    if (S.coverage_avg < S.min_cover) need.push(`atteindre ${S.min_cover} % de radiographie (actuellement ${S.coverage_avg} %)`);
    if (S.messages_count < S.min_messages) need.push(`répondre à au moins ${S.min_messages} questions de HAL 9000 (${S.messages_count} faites)`);
    head = `<div class="eyebrow">Statut de votre dossier</div><h3 style="font-size:22px;margin:6px 0 4px">Entretien en cours avec HAL 9000</h3>
      <p class="muted small" style="margin:0">Quand votre radiographie est suffisante, vous validez votre dossier. Votre professeur vous répond ensuite <b>sous ${S.review_days} jours maximum</b>.</p>
      ${S.can_submit ? `<button class="btn primary block" id="sub2" style="margin-top:14px">Soumettre mon dossier</button><div class="muted small" style="margin-top:8px;text-align:center">Vous pourrez continuer à compléter votre fiche après soumission.</div>` : `<div class="notice">Pour pouvoir soumettre : ${need.map(esc).join(' et ')}.</div>`}`;
  } else if (st === 'reponse_prete') {
    head = `<div class="eyebrow">Statut de votre dossier</div><h3 style="font-size:22px;margin:6px 0 8px">Votre réponse est prête</h3><span class="pill green">Réponse disponible</span>${S.admin_note ? `<div class="note"><b>Message de votre professeur</b>${esc(S.admin_note)}</div>` : '<p class="muted small">Votre professeur a traité votre dossier et vous contactera pour la suite.</p>'}`;
  } else {
    head = `<div class="eyebrow">Statut de votre dossier</div><h3 style="font-size:22px;margin:6px 0 10px">${esc(STATUS_LABEL[st])}</h3>
      <div style="display:flex;align-items:flex-end;gap:12px"><div class="big">${S.days_left}</div><div class="muted small" style="padding-bottom:3px">jour${S.days_left > 1 ? 's' : ''} maximum avant réponse<br>au plus tard le <b style="color:var(--ink)">${esc(fmtDate(S.due_at))}</b></div></div>
      <div class="notice" style="margin-bottom:0">Revenez sur ce site pour suivre l’avancement. En attendant, continuez avec HAL 9000 : plus votre fiche est précise, plus l’accompagnement sera adapté.</div>${S.admin_note ? `<div class="note"><b>Message de votre professeur</b>${esc(S.admin_note)}</div>` : ''}`;
  }
  $('#sp-dossier').innerHTML = `<div class="card">${head}<div class="tl">${tl}</div><div id="rg-wrap" style="margin-top:16px"></div>
    ${isMobile() ? `<button class="btn ghost block" id="go-chat" style="margin-top:14px">${st === 'brouillon' ? 'Continuer l’entretien' : 'Compléter ma fiche avec HAL 9000'}</button>` : ''}
    <details style="margin-top:16px"><summary class="muted small" style="cursor:pointer;min-height:36px;display:flex;align-items:center">Mon compte · ${esc(S.public_id)}</summary>
      <p class="muted small">Inscrit le ${esc(fmtDate(S.created_at))}.<br>Vous pouvez supprimer définitivement votre compte, votre fiche et vos conversations.</p><button class="btn danger sm" id="del-acc">Supprimer mon compte</button></details></div>`;
  const s2 = $('#sub2'); if (s2) s2.onclick = doSubmit; const g = $('#go-chat'); if (g) g.onclick = () => setView('chat');
  $('#del-acc').onclick = async () => { const pw = prompt('Pour supprimer définitivement votre compte, entrez votre mot de passe :'); if (!pw) return; try { await api('delete_account', {password: pw}); location.reload(); } catch (e) { alert(e.message); } };
}
async function doSubmit() {
  if (!confirm('Valider votre dossier et l’envoyer à votre professeur ?\n\nVous aurez une réponse sous ' + S.review_days + ' jours maximum. Vous pourrez continuer à enrichir votre fiche avec HAL 9000.')) return;
  try { const r = await api('submit'); S = r.state; renderAll(); addSys('Dossier validé et envoyé. Réponse sous ' + S.review_days + ' jours maximum.'); setView('dossier'); } catch (e) { alert(e.message); }
}

/* Chat */
function scrollLog() { const l = $('#log'); if (l) requestAnimationFrame(() => l.scrollTop = l.scrollHeight); }
function addBubble(role, text, date) {
  const d = document.createElement('div'); d.className = 'msg ' + (role === 'user' ? 'me' : 'ai'); d.textContent = text;
  if (date) { const t = document.createElement('time'); t.textContent = fmtT(date); d.appendChild(t); }
  $('#log').appendChild(d); scrollLog(); return d;
}
function addSys(t) { const d = document.createElement('div'); d.className = 'sys'; d.textContent = t; $('#log').appendChild(d); scrollLog(); }
async function loadHistory() {
  try {
    const r = await api('state'); S = r.state; const msgs = r.messages; $('#log').innerHTML = '';
    if (!msgs.length) addBubble('assistant', INTRO);
    else { let last = ''; msgs.forEach(m => { const day = (m.created_at || '').slice(0, 10); if (day !== last) { addSys(fmtDate(m.created_at)); last = day; } addBubble(m.role, m.content, m.created_at); }); if (STATUS_LABEL[S.status] && S.status !== 'brouillon') addSys('Dossier : ' + STATUS_LABEL[S.status].toLowerCase() + '. Vous pouvez continuer à compléter votre fiche.'); }
    if (!r.keys) addSys('⚠ HAL 9000 n’est pas encore configuré (clés API manquantes côté serveur).');
    QCM = null; renderQcm(); renderAll(); scrollLog();
    if (S.messages_count >= 2 && !(S.courses || []).length) loadCourses(false);
  } catch (e) { addBubble('assistant', 'Impossible de charger votre historique : ' + e.message); }
}
function setLive(on, t) { const l = $('#live'); l.classList.toggle('on', on); if (t) $('#live-t').textContent = t; }
function afterAnalysis(r, before) {
  S = r.state; renderAll();
  const d = r.delta || 0;
  if (d > 0) { toast('Radiographie +' + d + ' % · ' + (Number(S.completeness) || 0) + ' %'); const rg = $('#ring'); if (rg) { rg.classList.add('flash'); } }
  if (r.courses_stale) loadCourses(false);
}
async function sendMsg(text) {
  text = (text || '').trim(); if (!text || sending) return; sending = true; QCM = null; renderQcm();
  const inp = $('#inp'), btn = $('#send'); btn.disabled = true; inp.value = ''; autosize(inp);
  addBubble('user', text, new Date().toISOString().replace('T', ' ').slice(0, 19));
  const w = document.createElement('div'); w.className = 'msg ai'; w.innerHTML = '<span class="typing"><i></i><i></i><i></i></span>'; $('#log').appendChild(w); scrollLog();
  setLive(true, 'HAL 9000 réfléchit et analyse vos réponses en parallèle…');
  try {
    const r = await api('chat', {message: text}); w.remove(); addBubble('assistant', r.answer, r.created_at); QCM = r.qcm || null; renderQcm(); afterAnalysis(r);
    if (!r.analysis_ok && !reanalyzed) { reanalyzed = true; setLive(true, 'Mise à jour de votre radiographie…'); try { const a = await api('reanalyze'); afterAnalysis(a); } catch (e) {} reanalyzed = false; }
  } catch (e) {
    w.remove(); if (e.data && e.data.state) { S = e.data.state; renderAll(); }
    const msgs = $$('#log .msg.me'); const lastMe = msgs[msgs.length - 1]; if (lastMe) lastMe.remove();
    const d = addBubble('assistant', e.message); d.style.borderColor = 'var(--red)';
    const retry = document.createElement('button'); retry.className = 'btn sm ghost'; retry.style.marginTop = '8px'; retry.textContent = 'Renvoyer mon message';
    retry.onclick = () => { d.remove(); sendMsg(text); }; d.appendChild(retry);
  } finally { sending = false; btn.disabled = false; setLive(false); if (!isMobile()) inp.focus(); }
}

/* [ADDON] Extensions d'interface : exposez window.VOANH_ADDON = { hooks... } ou chargez addon_ui.js ici */
/* ================== INIT ================== */
if (BOOT.mode === 'member') renderMember(); else renderAuth();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<!-- [ADDON] <script src="addon_ui.js"></script> — widgets et outils d'interface supplémentaires -->
</body>
</html>
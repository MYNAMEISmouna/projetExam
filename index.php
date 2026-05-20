<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — index.php                                   ║
 * ║  Page d'accueil avec liste des événements (AJAX)            ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

session_start();
require_once 'config/db.php';

// Récupérer les statistiques pour le hero
$pdo = getDB();
$stats = getHeroStats($pdo);

function getHeroStats($pdo) {
    try {
        $stmt = $pdo->query("
            SELECT 
                (SELECT COUNT(*) FROM events) as total_events,
                (SELECT COUNT(*) FROM registrations) as total_registered,
                (SELECT COUNT(*) FROM events e 
                 WHERE (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) >= e.capacity) as full_events,
                (SELECT COUNT(*) FROM registrations 
                 WHERE registered_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as new_24h
        ");
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return ['total_events' => 0, 'total_registered' => 0, 'full_events' => 0, 'new_24h' => 0];
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>EventHub Pro — Plateforme de gestion d'événements</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet" />
  <style>
    :root {
      --navy:  #0f1f3d;
      --blue:  #2563eb;
      --amber: #f59e0b;
      --teal:  #0d9488;
      --slate: #64748b;
    }
    * { box-sizing: border-box; }
    body { font-family: 'DM Sans', sans-serif; background: #f1f5f9; color: #1e293b; }
    .font-display, h1, h2, h3, h4 { font-family: 'Syne', sans-serif; }

    .hero-bg {
      background: linear-gradient(135deg, #0f1f3d 0%, #1e3a5f 45%, #0c4a6e 100%);
      background-size: 200% 200%;
      animation: grad 10s ease infinite;
    }
    @keyframes grad { 0%,100%{background-position:0% 50%} 50%{background-position:100% 50%} }

    .dot-bg {
      background-image: radial-gradient(circle, rgba(255,255,255,.07) 1px, transparent 1px);
      background-size: 26px 26px;
    }

    .event-card { transition: transform .22s ease, box-shadow .22s ease; }
    .event-card:hover { transform: translateY(-5px); box-shadow: 0 18px 40px rgba(15,31,61,.14); }

    .badge {
      font-family: 'Syne', sans-serif;
      font-size: .64rem; letter-spacing: .07em;
      text-transform: uppercase; font-weight: 700;
      padding: 3px 10px; border-radius: 99px;
    }

    .cap-bar { height: 5px; border-radius: 99px; background: #e2e8f0; overflow: hidden; }
    .cap-bar-fill { height: 100%; border-radius: 99px; transition: width .6s ease; }

    @keyframes shimmer {
      0%   { background-position: -400px 0; }
      100% { background-position:  400px 0; }
    }
    .skeleton {
      background: linear-gradient(90deg, #e2e8f0 25%, #f8fafc 50%, #e2e8f0 75%);
      background-size: 800px 100%;
      animation: shimmer 1.4s infinite;
      border-radius: 6px;
    }

    #toast-container { position:fixed; bottom:24px; right:24px; z-index:999; display:flex; flex-direction:column; gap:10px; }
    .toast {
      min-width:280px; padding:14px 18px; border-radius:10px;
      color:#fff; font-size:.9rem; font-family:'DM Sans',sans-serif;
      box-shadow: 0 8px 24px rgba(0,0,0,.2);
      animation: slideIn .3s ease;
    }
    @keyframes slideIn { from{transform:translateX(120%);opacity:0} to{transform:translateX(0);opacity:1} }
    .toast.success { background:#16a34a; }
    .toast.error   { background:#dc2626; }
    .toast.info    { background:#2563eb; }
    .toast.warning { background:#f59e0b; }

    .modal-overlay {
      position:fixed; inset:0; z-index:50;
      background:rgba(15,31,61,.55); backdrop-filter:blur(5px);
      display:flex; align-items:center; justify-content:center;
      animation:fadeIn .2s ease;
    }
    @keyframes fadeIn { from{opacity:0} to{opacity:1} }
    .modal-box {
      background:#fff; border-radius:16px;
      width:min(560px,94vw); max-height:90vh; overflow-y:auto;
      box-shadow:0 32px 64px rgba(15,31,61,.25);
      animation:popIn .25s ease;
    }
    @keyframes popIn { from{transform:scale(.92);opacity:0} to{transform:scale(1);opacity:1} }

    .form-input {
      width:100%; padding:10px 14px;
      border:1.5px solid #cbd5e1; border-radius:8px;
      font-family:'DM Sans',sans-serif; font-size:.95rem;
      background:#fff; color:#1e293b;
      transition:border-color .2s, box-shadow .2s; outline:none;
    }
    .form-input:focus { border-color:#2563eb; box-shadow:0 0 0 3px rgba(37,99,235,.12); }

    .spinner {
      width:17px; height:17px;
      border:2.5px solid rgba(255,255,255,.35); border-top-color:#fff;
      border-radius:50%; animation:spin .7s linear infinite; display:inline-block;
    }
    @keyframes spin { to{transform:rotate(360deg)} }

    .tab-btn {
      font-family:'Syne',sans-serif; font-size:.75rem; font-weight:700;
      letter-spacing:.06em; text-transform:uppercase;
      padding:8px 18px; border-radius:99px; cursor:pointer; transition:all .2s;
    }
    .tab-btn.active { background:#0f1f3d; color:#fff; }
    .tab-btn:not(.active) { background:transparent; color:#64748b; }
    .tab-btn:not(.active):hover { background:#e2e8f0; }

    .nav-link {
      font-family:'Syne',sans-serif; font-size:.78rem; font-weight:600;
      letter-spacing:.07em; text-transform:uppercase;
      color:rgba(255,255,255,.65); transition:color .2s;
      padding-bottom:2px; border-bottom:2px solid transparent;
    }
    .nav-link:hover { color:#fff; }
    .nav-link.active { color:#f59e0b; border-bottom-color:#f59e0b; }

    .stat-num { font-family:'Syne',sans-serif; font-size:2.4rem; font-weight:800; line-height:1; }
    .kpi { background:#fff; border-radius:16px; padding:20px; border:1px solid #e2e8f0; }
    .chart-bar { transition: height 0.5s ease; }
  </style>
</head>
<body>

<!-- NAV -->
<nav class="hero-bg dot-bg sticky top-0 z-40 shadow-lg">
  <div class="max-w-6xl mx-auto px-6 py-4 flex items-center justify-between">
    <div class="flex items-center gap-3">
      <div class="w-8 h-8 rounded-lg flex items-center justify-center" style="background:#f59e0b">
        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
        </svg>
      </div>
      <span class="font-display text-white text-lg font-bold">EventHub <span style="color:#f59e0b">Pro</span></span>
    </div>
    <div class="hidden md:flex items-center gap-7">
      <button class="nav-link active" onclick="showSection('events',this)">Événements</button>
      <button class="nav-link" onclick="showSection('dashboard',this)">Dashboard</button>
      <button class="nav-link" onclick="showSection('create',this)">Créer</button>
    </div>
    <div class="flex items-center gap-3" id="nav-right">
      <div class="w-2 h-2 rounded-full bg-green-400 animate-pulse"></div>
      <span class="text-white/50 text-xs font-display">Live</span>
      <?php if (isset($_SESSION['user_id'])): ?>
        <span class="text-white text-xs font-display" style="background:#2563eb; padding:4px 10px; border-radius:20px;"><?= htmlspecialchars($_SESSION['user_role']) ?></span>
        <span class="text-white/70 text-xs"><?= htmlspecialchars($_SESSION['user_email']) ?></span>
        <button onclick="logout()" class="ml-2 text-white/70 hover:text-white text-xs">Déconnexion</button>
      <?php else: ?>
        <button onclick="openLogin()" class="ml-3 px-4 py-2 rounded-lg text-xs font-display font-bold tracking-widest uppercase" style="background:#f59e0b; color:#0f1f3d">Connexion</button>
      <?php endif; ?>
    </div>
  </div>
</nav>

<!-- HERO -->
<section class="hero-bg dot-bg py-14 px-6">
  <div class="max-w-6xl mx-auto grid md:grid-cols-2 gap-12 items-center">
    <div>
      <span class="inline-block badge mb-4 text-xs" style="background:rgba(245,158,11,.2);color:#f59e0b">
        MVP · Examen PHP Avancé · ENSA Marrakech
      </span>
      <h1 class="text-4xl md:text-5xl font-display font-extrabold text-white leading-tight mb-4">
        Gérez vos<br/><span style="color:#f59e0b">événements</span><br/>intelligemment
      </h1>
      <p class="text-slate-300 text-sm leading-relaxed mb-8">
        Plateforme de gestion d'événements — Inscriptions, tickets PDF,<br/>notifications email, statistiques temps réel.
      </p>
      <div class="flex flex-wrap gap-3">
        <button onclick="showSection('events', document.querySelectorAll('.nav-link')[0])"
          class="px-6 py-3 rounded-xl font-display font-bold text-sm text-white"
          style="background:#2563eb">Voir les événements →</button>
        <button onclick="showSection('create', document.querySelectorAll('.nav-link')[2])"
          class="px-6 py-3 rounded-xl font-display font-bold text-sm border border-white/20 text-white hover:bg-white/10 transition">
          + Créer un événement</button>
      </div>
    </div>
    <div class="grid grid-cols-2 gap-4">
      <div class="rounded-2xl p-5" style="background:rgba(255,255,255,.08)">
        <div class="stat-num text-white" id="h-total"><?= $stats['total_events'] ?></div>
        <div class="text-white/50 text-sm mt-1 font-display">Événements</div>
      </div>
      <div class="rounded-2xl p-5" style="background:rgba(255,255,255,.08)">
        <div class="stat-num text-white" id="h-inscrits"><?= $stats['total_registered'] ?></div>
        <div class="text-white/50 text-sm mt-1 font-display">Inscrits</div>
      </div>
      <div class="rounded-2xl p-5" style="background:rgba(255,255,255,.08)">
        <div class="stat-num" style="color:#f59e0b" id="h-complets"><?= $stats['full_events'] ?></div>
        <div class="text-white/50 text-sm mt-1 font-display">Complets</div>
      </div>
      <div class="rounded-2xl p-5" style="background:rgba(255,255,255,.08)">
        <div class="stat-num text-teal-400" id="h-new24"><?= $stats['new_24h'] ?></div>
        <div class="text-white/50 text-sm mt-1 font-display">Nouvelles 24h</div>
      </div>
    </div>
  </div>
</section>

<!-- MAIN -->
<main class="max-w-6xl mx-auto px-6 py-10">

  <section id="sec-events">
    <div class="flex flex-col md:flex-row gap-4 mb-8 items-start md:items-center">
      <div class="relative flex-1">
        <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
        </svg>
        <input id="search-input" type="text" placeholder="Rechercher un événement…" class="form-input pl-10" oninput="debounceSearch()" />
      </div>
      <div class="flex gap-2 flex-wrap">
        <select id="filter-cat" class="form-input w-auto text-sm" onchange="loadEvents()">
          <option value="">Toutes catégories</option>
          <option value="tech">Tech</option>
          <option value="design">Design</option>
          <option value="business">Business</option>
          <option value="science">Science</option>
        </select>
        <select id="filter-places" class="form-input w-auto text-sm" onchange="loadEvents()">
          <option value="">Toutes places</option>
          <option value="1">Avec places dispo</option>
        </select>
      </div>
    </div>

    <div class="flex gap-2 mb-7 bg-white border border-slate-200 p-1 rounded-full w-fit shadow-sm">
      <button class="tab-btn active" onclick="filterTab('all',this)">Tous</button>
      <button class="tab-btn" onclick="filterTab('upcoming',this)">À venir</button>
      <button class="tab-btn" onclick="filterTab('full',this)">Complets</button>
    </div>

    <div id="events-grid" class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6"></div>
  </section>

  <section id="sec-dashboard" class="hidden">
    <div class="flex items-center justify-between mb-8">
      <div>
        <h2 class="font-display text-2xl font-bold text-slate-900">Dashboard Organisateur</h2>
        <p class="text-slate-500 text-sm mt-1">Mise à jour automatique toutes les <b class="text-blue-600">30s</b></p>
      </div>
      <div class="flex items-center gap-2 bg-white border border-slate-200 px-4 py-2 rounded-full shadow-sm">
        <div class="w-2.5 h-2.5 rounded-full bg-green-400 animate-pulse"></div>
        <span id="last-update" class="text-xs text-slate-500">En attente…</span>
      </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
      <div class="kpi">
        <p class="text-xs font-display font-bold text-slate-500 uppercase tracking-widest mb-3">Total inscrits</p>
        <div class="stat-num text-slate-900" id="d-total">—</div>
        <p class="text-xs text-slate-400 mt-2">tous événements</p>
      </div>
      <div class="kpi">
        <p class="text-xs font-display font-bold text-slate-500 uppercase tracking-widest mb-3">Nouvelles 24h</p>
        <div class="stat-num text-green-600" id="d-new">—</div>
        <p class="text-xs text-slate-400 mt-2">inscriptions récentes</p>
      </div>
      <div class="kpi">
        <p class="text-xs font-display font-bold text-slate-500 uppercase tracking-widest mb-3">Taux moyen</p>
        <div class="stat-num text-amber-500" id="d-taux">—</div>
        <p class="text-xs text-slate-400 mt-2">de remplissage</p>
      </div>
      <div class="kpi">
        <p class="text-xs font-display font-bold text-slate-500 uppercase tracking-widest mb-3">Alertes 80%</p>
        <div class="stat-num text-red-500" id="d-alert">—</div>
        <p class="text-xs text-slate-400 mt-2">seuil atteint</p>
      </div>
    </div>

    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-sm mb-6">
      <h3 class="font-display font-bold text-slate-900 text-base mb-5">Top 3 — Événements les plus remplis</h3>
      <div id="top-list" class="space-y-4"></div>
    </div>

    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-sm">
      <h3 class="font-display font-bold text-slate-900 text-base mb-5">Tous les événements</h3>
      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-slate-200">
              <th class="text-left py-3 px-4 font-display font-bold text-slate-600">Événement</th>
              <th class="text-left py-3 px-4 font-display font-bold text-slate-600">Catégorie</th>
              <th class="text-center py-3 px-4 font-display font-bold text-slate-600">Inscriptions</th>
              <th class="text-left py-3 px-4 font-display font-bold text-slate-600">Progression</th>
              <th class="text-center py-3 px-4 font-display font-bold text-slate-600">Statut</th>
            </tr>
          </thead>
          <tbody id="events-table-body"></tbody>
        </table>
      </div>
    </div>
  </section>

  <section id="sec-create" class="hidden">
    <div class="max-w-2xl mx-auto">
      <div class="mb-8">
        <h2 class="font-display text-2xl font-bold text-slate-900">Créer un événement</h2>
        <p class="text-slate-500 text-sm mt-1">Les champs marqués * sont obligatoires.</p>
      </div>
      <div class="bg-white rounded-2xl p-8 border border-slate-200 shadow-sm">
        <div class="space-y-5">
          <div>
            <label class="block text-xs font-display font-bold text-slate-600 uppercase tracking-widest mb-1">Titre *</label>
            <input type="text" id="f-title" class="form-input" placeholder="Ex : DevFest Marrakech 2025" />
          </div>
          <div>
            <label class="block text-xs font-display font-bold text-slate-600 uppercase tracking-widest mb-1">Description *</label>
            <textarea id="f-desc" rows="3" class="form-input resize-none" placeholder="Décrivez votre événement…"></textarea>
          </div>
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-display font-bold text-slate-600 uppercase tracking-widest mb-1">Date *</label>
              <input type="datetime-local" id="f-date" class="form-input" />
            </div>
            <div>
              <label class="block text-xs font-display font-bold text-slate-600 uppercase tracking-widest mb-1">Lieu *</label>
              <input type="text" id="f-lieu" class="form-input" placeholder="Ex : ENSA Marrakech" />
            </div>
          </div>
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-display font-bold text-slate-600 uppercase tracking-widest mb-1">Capacité *</label>
              <input type="number" id="f-cap" min="1" class="form-input" placeholder="50" />
            </div>
            <div>
              <label class="block text-xs font-display font-bold text-slate-600 uppercase tracking-widest mb-1">Catégorie *</label>
              <select id="f-cat" class="form-input">
                <option value="">— Choisir —</option>
                <option value="tech">Tech</option>
                <option value="design">Design</option>
                <option value="business">Business</option>
                <option value="science">Science</option>
              </select>
            </div>
          </div>
          <div>
            <label class="block text-xs font-display font-bold text-slate-600 uppercase tracking-widest mb-1">Email organisateur *</label>
            <input type="email" id="f-email" class="form-input" placeholder="organisateur@example.ma" />
          </div>
          <button onclick="submitCreate()" class="w-full py-3 rounded-xl font-display font-bold text-sm text-white flex items-center justify-center gap-2" style="background:#2563eb" id="btn-create">
            <span id="lbl-create">Créer l'événement</span>
            <span id="spn-create" class="spinner hidden"></span>
          </button>
        </div>
      </div>
    </div>
  </section>
</main>

<!-- MODAL INSCRIPTION -->
<div id="modal-reg" class="modal-overlay hidden">
  <div class="modal-box">
    <div class="p-6 border-b border-slate-100 flex items-start justify-between">
      <div>
        <h3 class="font-display font-bold text-slate-900 text-lg" id="m-title">Inscription</h3>
        <p class="text-slate-500 text-sm mt-1" id="m-info">—</p>
      </div>
      <button onclick="closeReg()" class="text-slate-400 hover:text-slate-700 text-xl font-bold leading-none">✕</button>
    </div>
    <div class="p-6 space-y-4">
      <div>
        <label class="block text-xs font-display font-bold text-slate-600 uppercase tracking-widest mb-1">Nom complet *</label>
        <input id="r-name" type="text" class="form-input" placeholder="Votre nom" />
      </div>
      <div>
        <label class="block text-xs font-display font-bold text-slate-600 uppercase tracking-widest mb-1">Email *</label>
        <input id="r-email" type="email" class="form-input" placeholder="votre@email.ma" />
      </div>
      <div class="rounded-xl p-4 bg-slate-50 border border-slate-200">
        <div class="flex justify-between text-xs font-display font-bold mb-2">
          <span class="text-slate-500">Places restantes</span>
          <span class="text-slate-900" id="m-places">—</span>
        </div>
        <div class="cap-bar"><div class="cap-bar-fill" id="m-bar" style="width:0%;background:#2563eb"></div></div>
      </div>
      <button onclick="submitReg()" id="btn-reg" class="w-full py-3 rounded-xl font-display font-bold text-sm text-white flex items-center justify-center gap-2" style="background:#2563eb">
        <span id="lbl-reg">S'inscrire &amp; recevoir le ticket PDF</span>
        <span id="spn-reg" class="spinner hidden"></span>
      </button>
    </div>
  </div>
</div>

<!-- MODAL LOGIN -->
<div id="modal-login" class="modal-overlay hidden">
  <div class="modal-box" style="max-width:380px">
    <div class="p-6 border-b border-slate-100 flex justify-between items-center">
      <h3 class="font-display font-bold text-slate-900 text-lg">Connexion Organisateur</h3>
      <button onclick="closeLoginModal()" class="text-slate-400 hover:text-slate-700 text-xl font-bold leading-none">&times;</button>
    </div>
    <div class="p-6 space-y-4">
      <div id="login-error" class="hidden p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm"></div>
      <div>
        <label class="block text-xs font-display font-bold text-slate-600 uppercase tracking-widest mb-1">Email</label>
        <input type="email" id="login-email" class="form-input" placeholder="walid.bouarifi@gmail.com" value="walid.bouarifi@gmail.com" />
      </div>
      <div>
        <label class="block text-xs font-display font-bold text-slate-600 uppercase tracking-widest mb-1">Mot de passe</label>
        <input type="password" id="login-password" class="form-input" placeholder="password123" value="password123" />
      </div>
      <button onclick="realLogin()" id="btn-login" class="w-full py-3 rounded-xl font-display font-bold text-sm text-white flex items-center justify-center gap-2" style="background:#0f1f3d">
        <span id="lbl-login">Se connecter</span>
        <span id="spn-login" class="spinner hidden"></span>
      </button>
      <button onclick="closeLoginModal()" class="w-full py-2 text-sm text-slate-400 hover:text-slate-600">Annuler</button>
    </div>
  </div>
</div>

<!-- TOAST CONTAINER -->
<div id="toast-container"></div>

<footer class="mt-16 border-t border-slate-200 py-8 px-6 bg-white">
  <div class="max-w-6xl mx-auto flex flex-col md:flex-row items-center justify-between gap-4">
    <div class="flex items-center gap-2">
      <span class="font-display font-bold text-sm text-slate-900">EventHub Pro</span>
      <span class="text-slate-300">·</span>
      <span class="text-xs text-slate-400">MVP Examen PHP · 4ème Année · ENSA Marrakech · Univ. Cadi Ayyad</span>
    </div>
    <div class="flex gap-3 text-xs text-slate-400 font-display">
      <span>PDO</span><span>·</span>
      <span>PHPMailer</span><span>·</span>
      <span>TCPDF</span><span>·</span>
      <span>Fetch API</span>
    </div>
  </div>
</footer>

<script>
const CATEGORY_COLORS = {
  tech:     { bg: '#DBEAFE', text: '#1D4ED8', primary: '#2563EB' },
  design:   { bg: '#EDE9FE', text: '#6D28D9', primary: '#7C3AED' },
  business: { bg: '#FEF3C7', text: '#B45309', primary: '#EA580C' },
  science:  { bg: '#DCFCE7', text: '#15803D', primary: '#16A34A' }
};

let currentTab = 'all';
let selectedEvent = null;
let debTimer = null;
let dashTimer = null;
let previousFullEvents = [];

function showSection(id, btn) {
  ['events', 'dashboard', 'create'].forEach(s =>
    document.getElementById('sec-' + s).classList.toggle('hidden', s !== id));
  document.querySelectorAll('.nav-link').forEach(b => b.classList.remove('active'));
  if (btn) btn.classList.add('active');
  if (id === 'events') loadEvents();
  if (id === 'dashboard') startDashboard();
}

function filterTab(tab, el) {
  currentTab = tab;
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  el.classList.add('active');
  loadEvents();
}

async function loadEvents() {
  const keyword = document.getElementById('search-input').value;
  const category = document.getElementById('filter-cat').value;
  const hasPlaces = document.getElementById('filter-places').value === '1';
  
  showSkeletons();
  
  try {
    const response = await fetch('api/events.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ keyword, category, has_places: hasPlaces, tab: currentTab })
    });
    
    if (!response.ok) throw new Error('HTTP ' + response.status);
    const data = await response.json();
    
    if (data.success) {
      renderEventCards(data.data);
      updateHeroStatsFromAPI();
    } else {
      showGridError(data.error || 'Erreur de chargement');
    }
  } catch (err) {
    console.error('[loadEvents]', err);
    showToast('Impossible de charger les événements.', 'error');
    showGridError('Erreur de connexion au serveur');
  }
}

function renderEventCards(events) {
  const grid = document.getElementById('events-grid');
  
  if (!events || events.length === 0) {
    grid.innerHTML = `<div class="col-span-3 text-center py-16">
      <div class="text-5xl mb-4">🔍</div>
      <p class="font-display font-bold text-slate-600">Aucun événement trouvé</p>
      <p class="text-slate-400 text-sm mt-2">Modifiez vos critères de recherche</p>
    </div>`;
    return;
  }
  
  grid.innerHTML = events.map(e => {
    const pct = e.fill_percentage || 0;
    const isFull = e.available_places <= 0;
    const isWarn = pct >= 80 && !isFull;
    const colors = CATEGORY_COLORS[e.category] || { bg: '#F1F5F9', text: '#334155', primary: '#64748B' };
    const barColor = isFull ? '#DC2626' : isWarn ? '#F59E0B' : colors.primary;
    
    return `
    <div class="event-card bg-white rounded-2xl border border-slate-200 overflow-hidden flex flex-col shadow-sm" data-event-id="${e.id}">
      <div class="h-2" style="background:${colors.primary}"></div>
      <div class="p-5 flex flex-col flex-1">
        <div class="flex items-start gap-2 mb-3 flex-wrap">
          <span class="badge" style="background:${colors.bg};color:${colors.text}">${escapeHtml(e.category)}</span>
          ${isFull ? '<span class="badge" style="background:#FEE2E2;color:#DC2626">Complet</span>' : ''}
          ${isWarn ? '<span class="badge" style="background:#FEF3C7;color:#B45309">🔥 Quasi plein</span>' : ''}
        </div>
        <h3 class="font-display font-bold text-base text-slate-900 mb-1 leading-snug">${escapeHtml(e.title)}</h3>
        <p class="text-xs text-slate-500 mb-1">📅 ${formatDate(e.event_date)}</p>
        <p class="text-xs text-slate-500 mb-3">📍 ${escapeHtml(e.location)}</p>
        <p class="text-xs text-slate-600 leading-relaxed flex-1">${escapeHtml(e.description)}</p>
        <div class="mt-4">
          <div class="flex justify-between text-xs font-display font-bold mb-1">
            <span class="text-slate-400">Capacité</span>
            <span style="color:${barColor}" id="places-${e.id}">${e.registered_count} / ${e.capacity}</span>
          </div>
          <div class="cap-bar">
            <div class="cap-bar-fill" id="bar-${e.id}" style="width:${pct}%; background:${barColor}"></div>
          </div>
          ${!isFull ? `<p class="text-xs text-slate-400 mt-1">${e.available_places} place(s) restante(s)</p>` : ''}
        </div>
        <button id="btn-${e.id}" ${isFull ? 'disabled' : `onclick="openReg(${e.id})"`} class="mt-4 w-full py-2.5 rounded-xl font-display font-bold text-xs text-white tracking-wide transition ${isFull ? 'opacity-40 cursor-not-allowed' : 'hover:opacity-90'}" style="background:${isFull ? '#94A3B8' : colors.primary}">
          ${isFull ? 'Complet' : "S'inscrire →"}
        </button>
      </div>
    </div>`;
  }).join('');
}

async function registerToEvent(eventId, name, email) {
  setButtonLoading('btn-reg', true, 'Inscription en cours…');
  
  try {
    const response = await fetch('events/register.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ event_id: eventId, name, email })
    });
    
    const data = await response.json();
    
    if (data.success) {
      closeReg();
      showToast('Inscription réussie ! Votre ticket PDF vous sera envoyé par email.', 'success');
      if (data.event) updateEventCard(eventId, data.event);
      if (data.alert_sent) showToast('⚠️ Alerte 80% envoyée à l\'organisateur', 'warning');
    } else {
      showToast(data.error || 'Erreur lors de l\'inscription.', 'error');
    }
  } catch (err) {
    console.error('[registerToEvent]', err);
    showToast('Erreur réseau. Veuillez réessayer.', 'error');
  } finally {
    setButtonLoading('btn-reg', false, "S'inscrire & recevoir le ticket PDF");
  }
}

function updateEventCard(eventId, eventData) {
  const placesSpan = document.getElementById(`places-${eventId}`);
  const bar = document.getElementById(`bar-${eventId}`);
  const btn = document.getElementById(`btn-${eventId}`);
  
  if (placesSpan) placesSpan.textContent = `${eventData.registered_count} / ${eventData.capacity}`;
  if (bar) bar.style.width = `${eventData.fill_percentage || 0}%`;
  if (btn && eventData.is_full) {
    btn.disabled = true;
    btn.textContent = 'Complet';
    btn.style.background = '#94A3B8';
    btn.removeAttribute('onclick');
  }
}

function debounceSearch() {
  clearTimeout(debTimer);
  debTimer = setTimeout(loadEvents, 400);
}

function startDashboard() {
  if (dashTimer) clearInterval(dashTimer);
  fetchDashboardStats();
  dashTimer = setInterval(fetchDashboardStats, 30000);
}

async function fetchDashboardStats() {
  try {
    const response = await fetch('api/stats.php');
    if (!response.ok) throw new Error('HTTP ' + response.status);
    const data = await response.json();
    if (!data.success) throw new Error(data.error);
    
    const currentFull = data.per_event?.filter(e => e.is_full).map(e => e.id) || [];
    const newlyFull = currentFull.filter(id => !previousFullEvents.includes(id));
    if (newlyFull.length > 0) {
      const fullEvents = data.per_event.filter(e => newlyFull.includes(e.id));
      fullEvents.forEach(event => showToast(`⚠️ ${event.title} est COMPLET !`, 'warning'));
    }
    previousFullEvents = currentFull;
    
    animateCounter('d-total', data.summary.total_registered);
    animateCounter('d-new', data.summary.new_last_24h);
    animateCounter('d-alert', data.summary.alert_count);
    document.getElementById('d-taux').textContent = data.summary.avg_fill_pct + '%';
    renderTop3(data.top3);
    renderPerEventTable(data.per_event);
    document.getElementById('last-update').textContent = 'Mis à jour à ' + new Date().toLocaleTimeString('fr-FR');
  } catch (err) {
    console.error('[fetchDashboardStats]', err);
  }
}

function renderTop3(top3) {
  const container = document.getElementById('top-list');
  if (!container) return;
  if (!top3 || top3.length === 0) { container.innerHTML = '<div class="text-center py-8 text-slate-400">Aucune donnée</div>'; return; }
  const medals = ['🥇', '🥈', '🥉'];
  container.innerHTML = top3.map((event, index) => {
    const pct = event.fill_pct;
    const barColor = pct >= 80 ? '#f59e0b' : '#2563eb';
    return `<div class="flex items-center gap-4 p-3 rounded-xl bg-slate-50">
      <span class="font-display font-black text-2xl text-slate-200">${medals[index]}</span>
      <div class="flex-1">
        <p class="font-display font-bold text-sm text-slate-900 mb-1">${escapeHtml(event.title)}</p>
        <div class="cap-bar"><div class="cap-bar-fill" style="width:${pct}%;background:${barColor}"></div></div>
      </div>
      <span class="badge font-display" style="background:${pct>=80?'#FEF3C7':'#DBEAFE'};color:${pct>=80?'#B45309':'#1D4ED8'}">${pct}%</span>
    </div>`;
  }).join('');
}

function renderPerEventTable(events) {
  const container = document.getElementById('events-table-body');
  if (!container) return;
  if (!events || events.length === 0) { container.innerHTML = '<tr><td colspan="5" class="text-center py-8 text-slate-400">Aucun événement</td></tr>'; return; }
  container.innerHTML = events.map(e => {
    const colors = CATEGORY_COLORS[e.category] || { primary: '#64748B', bg: '#F1F5F9', text: '#334155' };
    return `<tr class="border-b border-slate-100 hover:bg-slate-50 transition">
      <td class="py-3 px-4 font-medium text-slate-800">${escapeHtml(e.title)}</td>
      <td class="py-3 px-4"><span class="badge" style="background:${colors.bg};color:${colors.text}">${e.category}</span></td>
      <td class="py-3 px-4 text-center">${e.registered}/${e.capacity}</td>
      <td class="py-3 px-4"><div class="flex items-center gap-2"><div class="flex-1 h-2 bg-slate-200 rounded-full overflow-hidden"><div class="h-full rounded-full transition-all duration-300" style="width: ${e.fill_pct}%; background: ${colors.primary}"></div></div><span class="text-xs font-bold ${e.fill_pct >= 80 ? 'text-amber-600' : 'text-slate-500'}">${e.fill_pct}%</span></div></td>
      <td class="py-3 px-4 text-center">${e.is_full ? '<span class="badge" style="background:#FEE2E2;color:#DC2626">Complet</span>' : `<span class="text-green-600 text-xs">${e.capacity - e.registered} places</span>`}</td>
    </tr>`;
  }).join('');
}

async function submitCreate() {
  const data = {
    title: document.getElementById('f-title').value.trim(),
    description: document.getElementById('f-desc').value.trim(),
    date: document.getElementById('f-date').value,
    location: document.getElementById('f-lieu').value.trim(),
    capacity: parseInt(document.getElementById('f-cap').value),
    category: document.getElementById('f-cat').value,
    organizer_email: document.getElementById('f-email').value.trim()
  };
  
  if (!data.title || !data.organizer_email || !data.date || !data.location || !data.capacity || !data.category) {
    showToast('Veuillez remplir tous les champs obligatoires', 'error');
    return;
  }
  
  setButtonLoading('btn-create', true, 'Création en cours…');
  
  try {
    const response = await fetch('events/create.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data)
    });
    const result = await response.json();
    if (result.success) {
      showToast('Événement créé avec succès !', 'success');
      ['f-title', 'f-desc', 'f-lieu', 'f-email', 'f-date', 'f-cap', 'f-cat'].forEach(id => document.getElementById(id).value = '');
      loadEvents();
    } else {
      showToast(result.error || 'Erreur lors de la création', 'error');
    }
  } catch (err) {
    showToast('Erreur réseau', 'error');
  } finally {
    setButtonLoading('btn-create', false, 'Créer l\'événement');
  }
}

async function openReg(eventId) {
  try {
    const response = await fetch('api/events.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ event_id: eventId })
    });
    const data = await response.json();
    const event = data.data?.find(e => e.id === eventId);
    if (event) {
      selectedEvent = event;
      document.getElementById('m-title').textContent = event.title;
      document.getElementById('m-info').textContent = formatDate(event.event_date) + ' · ' + event.location;
      const remaining = event.available_places;
      const pct = event.fill_percentage;
      document.getElementById('m-places').textContent = `${remaining} place${remaining > 1 ? 's' : ''} restante${remaining > 1 ? 's' : ''}`;
      document.getElementById('m-bar').style.width = pct + '%';
      document.getElementById('m-bar').style.background = pct >= 80 ? '#f59e0b' : '#2563eb';
      document.getElementById('modal-reg').classList.remove('hidden');
    }
  } catch (err) {
    showToast('Erreur lors du chargement de l\'événement', 'error');
  }
}

function closeReg() {
  document.getElementById('modal-reg').classList.add('hidden');
  selectedEvent = null;
  document.getElementById('r-name').value = '';
  document.getElementById('r-email').value = '';
}

function submitReg() {
  const name = document.getElementById('r-name').value.trim();
  const email = document.getElementById('r-email').value.trim();
  if (!name || !email) { showToast('Veuillez remplir tous les champs', 'error'); return; }
  if (!email.includes('@')) { showToast('Email invalide', 'error'); return; }
  if (selectedEvent) registerToEvent(selectedEvent.id, name, email);
}

// ══════════════════════════════════════════════════════════════════════════
// CONNEXION RÉELLE - Partie 2
// ══════════════════════════════════════════════════════════════════════════

async function realLogin() {
  const email = document.getElementById('login-email').value.trim();
  const password = document.getElementById('login-password').value.trim();
  const errorDiv = document.getElementById('login-error');
  
  if (!email || !password) {
    errorDiv.textContent = 'Veuillez remplir tous les champs';
    errorDiv.classList.remove('hidden');
    return;
  }
  
  const btn = document.getElementById('btn-login');
  const lbl = document.getElementById('lbl-login');
  const spinner = document.getElementById('spn-login');
  
  btn.disabled = true;
  lbl.classList.add('hidden');
  spinner.classList.remove('hidden');
  errorDiv.classList.add('hidden');
  
  try {
    const response = await fetch('auth/login_api.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, password })
    });
    const data = await response.json();
    
    if (data.success) {
      closeLoginModal();
      showToast('✅ Connexion réussie ! Bienvenue ' + data.user.name, 'success');
      location.reload();
    } else {
      errorDiv.textContent = data.error || 'Email ou mot de passe incorrect';
      errorDiv.classList.remove('hidden');
    }
  } catch (err) {
    errorDiv.textContent = 'Erreur de connexion au serveur';
    errorDiv.classList.remove('hidden');
  } finally {
    btn.disabled = false;
    lbl.classList.remove('hidden');
    spinner.classList.add('hidden');
  }
}

async function logout() {
  try {
    await fetch('auth/logout_api.php');
    location.reload();
  } catch (err) {
    console.error('[logout]', err);
  }
}

function openLogin() { 
  document.getElementById('modal-login').classList.remove('hidden');
  document.getElementById('login-error')?.classList.add('hidden');
}

function closeLoginModal() { 
  document.getElementById('modal-login').classList.add('hidden');
}

function showSkeletons(count = 3) {
  const grid = document.getElementById('events-grid');
  grid.innerHTML = Array.from({ length: count }, () => `<div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm"><div class="skeleton h-2 w-full mb-4 -mx-5 -mt-5" style="width:calc(100% + 40px); border-radius:0"></div><div class="skeleton h-5 w-3/4 mb-2 mt-2"></div><div class="skeleton h-3 w-1/2 mb-1"></div><div class="skeleton h-3 w-2/3 mb-4"></div><div class="skeleton h-2 w-full mb-4"></div><div class="skeleton h-9 w-28 rounded-xl"></div></div>`).join('');
}

function showGridError(message) {
  document.getElementById('events-grid').innerHTML = `<div class="col-span-3 text-center py-16"><div class="text-5xl mb-4">⚠️</div><p class="font-display font-bold text-red-600">${message}</p><button onclick="loadEvents()" class="mt-4 px-6 py-2 rounded-lg text-sm font-display font-bold text-white" style="background:#2563eb">Réessayer</button></div>`;
}

function showToast(message, type = 'info') {
  const container = document.getElementById('toast-container');
  const toast = document.createElement('div');
  toast.className = `toast ${type}`;
  toast.textContent = message;
  container.appendChild(toast);
  setTimeout(() => { toast.style.cssText = 'opacity:0; transform:translateX(120%); transition:all .3s ease;'; setTimeout(() => toast.remove(), 300); }, 3500);
}

function setButtonLoading(buttonId, loading, loadingText = 'Chargement…') {
  const btn = document.getElementById(buttonId);
  if (!btn) return;
  btn.disabled = loading;
  if (loading) {
    btn.dataset.originalText = btn.textContent;
    btn.innerHTML = `<span class="spinner"></span> ${loadingText}`;
  } else {
    btn.innerHTML = btn.dataset.originalText || loadingText;
  }
}

function animateCounter(elementId, target) {
  const el = document.getElementById(elementId);
  if (!el) return;
  const start = parseInt(el.textContent) || 0;
  const diff = target - start;
  const steps = 24;
  let step = 0;
  const timer = setInterval(() => {
    step++;
    el.textContent = Math.round(start + diff * (step / steps));
    if (step >= steps) { el.textContent = target; clearInterval(timer); }
  }, 20);
}

function formatDate(dateStr) {
  if (!dateStr) return '—';
  return new Date(dateStr).toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }).replace(':', 'h');
}

function escapeHtml(str) {
  if (!str) return '';
  return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

async function updateHeroStatsFromAPI() {
  try {
    const response = await fetch('api/stats.php');
    const data = await response.json();
    if (data.success) {
      animateCounter('h-total', data.summary.total_events);
      animateCounter('h-inscrits', data.summary.total_registered);
      animateCounter('h-complets', data.per_event?.filter(e => e.is_full).length || 0);
      animateCounter('h-new24', data.summary.new_last_24h);
    }
  } catch (err) { console.error('Hero stats update failed', err); }
}

document.getElementById('modal-reg')?.addEventListener('click', e => { if (e.target === e.currentTarget) closeReg(); });
document.getElementById('modal-login')?.addEventListener('click', e => { if (e.target === e.currentTarget) e.currentTarget.classList.add('hidden'); });

document.addEventListener('DOMContentLoaded', () => { loadEvents(); });
</script>
</body>
</html>
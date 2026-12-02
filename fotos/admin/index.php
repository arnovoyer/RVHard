<?php
/* ================================================================
 *  SBS GALERIE ADMIN – HAUPTSEITE (KEIN redirect! Loop-sicher!)
 *  Wenn nicht eingeloggt → FORMULAR DIREKT AUF DER SEITE + exit()
 *  Auf KEINEN FALL auf login.php weiterleiten → Loop-Gefahr!
 * ================================================================ */

require_once(__DIR__ . '/auth2.php');

/* Flash Msg holen */
$__msg = ''; $__mType = 'err';
if (!empty($_SESSION['fg2_msg']))  { $__msg = $_SESSION['fg2_msg'];  $__mType = ($_SESSION['fg2_mtype'] ?? 'err'); unset($_SESSION['fg2_msg'], $_SESSION['fg2_mtype']); }

/* WICHTIG! Nur WENN EINGELOGGT: Rest der Seite ausgeben! */
if (!fg2_logged()) {
    fg2_render_login_page($__msg, $__mType);
    exit; /* STOP! Kein Rest der Seite wird geladen wenn nicht eingeloggt! */
}

/* ---- Ab hier: NUR WENN EINGELOGGT! ---- */
$csrfToken   = fg2_csrf_token();
$currentUser = fg2_user();
$currentName = fg2_displayname();
?>
<!DOCTYPE html>
<html lang="de" data-theme="light">
<head>
    <script>
        (function () {
            try {
                var t = localStorage.getItem('rv-hard-theme');
                document.documentElement.setAttribute('data-theme', (t === 'dark' || t === 'light') ? t : 'light');
            } catch (e) {}
        })();
    </script>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Foto Admin – Bilder taggen &amp; events.json erzeugen | RV Hard</title>
    <meta name="robots" content="noindex, nofollow">
    <!-- 🔥🔥 SUBDOMAIN KOMPATIBEL! RELATIVE PFAD-ANGABEN! -->
    <script>
        (function() {
            /* Admin liegt immer in <base>/admin/! → Base ist immer eine Ebene über Admin */
            const scriptHere = String(window.location.pathname || '/');
            /* /fotos/admin/... → base = /fotos
               /admin/... → base = '' (Subdomain Root) */
            let b = '';
            const m = scriptHere.match(/^(.*)\/admin\/?$/i);
            if (m && m[1]) b = m[1].replace(/\/+$/,'');
            /* Falls im Base nichts gefunden /index.html o.ä */
            if (!b && (scriptHere.indexOf('/fotos/admin/') === 0 || scriptHere.endsWith('/fotos/admin/'))) b = '/fotos';
            const assetsBase = (b === '' ? '../assets/' : b.replace(/\/fotos$/,'') + '/assets/');
            const galerieBase = (b === '' ? '../assets/' : b + '/assets/');
            const logo = (b === '' ? '../assets/' : (b === '/fotos' ? '../../assets/' : b.replace(/\/[^/]+$/,'') + '/assets/')) + 'img/logo/favicon.png';
            document.write(`<link rel="icon" type="image/png" href="${logo}">`);
            document.write(`<link rel="stylesheet" href="${assetsBase}style.css">`);
            document.write(`<link rel="stylesheet" href="${galerieBase}galerie.css">`);
            document.write(`<link rel="stylesheet" href="${galerieBase}fonts.css?v=20261111">`);
            document.write('<link rel="stylesheet" href="https://rv-hard.at/assets/admin.css?v=20261103">');
            document.write('<script src="https://rv-hard.at/assets/admin.js?v=20261103"><\/script>');
        })();
    </script>
<link rel="stylesheet" href="../assets/vendor/fontawesome/css/all.min.css?v=20261111">
    <style>
        body { padding-top: calc(var(--a-topbar-h, 64px) + 24px); }

        /* Info-Box */
        .fg-guide {
            padding: 1.1rem 1.3rem; margin-bottom: 1.5rem;
            background: var(--site-surface-soft); color: var(--site-text);
            border-left: 4px solid var(--accent-yellow);
            border-radius: var(--radius-md);
        }
        .fg-guide ol { margin: 0.5rem 0 0 0; padding-left: 1.3rem; line-height: 1.75; }
        .fg-guide ol code { background: var(--site-surface); padding: 2px 5px; border-radius: var(--radius-sm); }

        .fg-step { margin-bottom: 2rem; }
        .fg-step__header {
            display: flex; align-items: center; gap: 0.8rem;
            margin-bottom: 1rem;
        }
        .fg-step__num {
            width: 38px; height: 38px; flex: 0 0 38px;
            background: linear-gradient(135deg, var(--accent-yellow), var(--accent-gold));
            color: #111; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700;
        }
        .fg-step__header h2 { margin: 0; font-size: 1.3rem; }

        .fg-grid-3 { display:grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
        @media (max-width: 800px) { .fg-grid-3 { grid-template-columns: 1fr; } }

        .fg-event-pick {
            padding: 1rem; border: 2px solid var(--site-border); border-radius: var(--radius-md); cursor:pointer;
            transition: all .18s ease; background: var(--site-surface);
        }
        .fg-event-pick:hover { border-color: var(--accent-yellow); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(255, 193, 7, 0.15); }
        .fg-event-pick.active { border-color: var(--accent-gold); background: var(--site-surface-soft); box-shadow: inset 0 0 0 2px var(--accent-gold); }
        .fg-event-pick .cat { display:inline-block; padding: 3px 9px; color:#111; font-size: 0.7rem; border-radius: var(--radius-pill); font-weight:700; margin-bottom: 0.4rem; letter-spacing: 0.03em; background: var(--accent-yellow); }
        .fg-event-pick h3 { margin: 0.15rem 0; font-size: 1rem; color: var(--site-heading); }
        .fg-event-pick small { color: var(--site-muted); font-size:0.8rem; display:block; margin-top:2px;}
        .fg-event-pick .count { margin-top: 0.5rem; font-size: 0.85rem; color: var(--site-muted); font-weight:600; }
        .fg-event-pick { position: relative; }
        .fg-event-pick.is-hidden { opacity: 0.6; border-style: dashed; }
        .fg-event-pick .hidebtn {
            position: absolute; top: 8px; right: 8px; z-index: 3;
            width: 30px; height: 30px; border-radius: var(--radius-sm); border: 1px solid var(--site-border);
            background: var(--site-surface); color: var(--site-muted); cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center; font-size: 13px;
            transition: all .15s;
        }
        .fg-event-pick .hidebtn:hover { border-color: var(--a-danger); color: var(--a-danger); }
        .fg-event-pick .hidebtn.on { background: var(--a-danger); border-color: var(--a-danger); color: #fff; }
        .fg-event-pick .hidebtn.on:hover { background: var(--a-danger-hover); color:#fff; }
        .fg-event-pick .hiddenbadge {
            display:inline-block; margin-left:6px; padding: 1px 7px; border-radius: var(--radius-pill);
            background: var(--a-danger); color:#fff; font-size:0.68rem; font-weight:700;
        }
        .fg-event-pick .pickactions {
            display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-top: 0.6rem;
        }
        .fg-event-pick .managebtn {
            display: inline-flex; align-items: center; gap: 6px; margin-top: 0;
            padding: 5px 10px; border-radius: var(--radius-sm); border: 1px solid var(--site-border); background: var(--site-surface);
            color: var(--link); font-size:0.8rem; font-weight:600; text-decoration:none;
        }
        .fg-event-pick .managebtn:hover { border-color: var(--accent-yellow); background: var(--site-surface-soft); }
        .fg-event-pick .iconbtn {
            display: inline-flex; align-items: center; gap: 6px; margin-top: 0;
            padding: 5px 9px; border-radius: var(--radius-sm); border: 1px solid var(--site-border); background: var(--site-surface);
            color: var(--site-muted); font-size:0.8rem; font-weight:600; cursor: pointer; font-family: inherit;
        }
        .fg-event-pick .iconbtn:hover { border-color: var(--accent-yellow); color: var(--site-heading); }
        .fg-event-pick .iconbtn.danger:hover { border-color: var(--a-danger); color: var(--a-danger); background: rgba(226,0,26,0.08); }
        .fg-ne { background: var(--site-surface-soft); border-radius: var(--radius-sm); padding:1rem; margin-bottom:1rem; }
        .fg-ne .row { display:grid; grid-template-columns: repeat(3, 1fr); gap:12px; }
        @media (max-width: 800px) { .fg-ne .row { grid-template-columns: 1fr; } }
        .fg-ne .actions { margin-top:0.75rem; display:flex; gap:0.5rem; flex-wrap:wrap; }

        /* Foto-Karte */
        .fg-photo-card {
            border: 2px solid var(--site-border);
            border-radius: var(--radius-md); overflow: hidden; background: var(--site-surface);
            transition: all .2s ease; display: flex; flex-direction: column;
        }
        .fg-photo-card.selected { border-color: var(--accent-yellow); box-shadow: 0 4px 12px rgba(255, 193, 7, 0.25); }
        .fg-photo-card__header { position: relative; background: var(--site-surface-soft); }
        .fg-photo-card__header img { width:100%; height: 180px; object-fit:cover; display:block; }
        .fg-photo-card__select { position: absolute; top: 8px; left: 8px; width: 22px; height: 22px; cursor:pointer; accent-color: var(--accent-gold); }
        .fg-photo-card__del {
            position: absolute; top: 8px; right: 8px; z-index: 3;
            width: 30px; height: 30px; border-radius: var(--radius-sm); border: 0;
            background: rgba(226,0,26,0.92); color: #fff; cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 13px; box-shadow: 0 2px 6px rgba(0,0,0,.35);
            transition: background .15s, transform .1s;
        }
        .fg-photo-card__del:hover { background: var(--a-danger); transform: scale(1.06); }
        .fg-photo-card__del:active { transform: scale(.96); }
        .fg-photo-card__body { padding: 10px 12px; display: flex; flex-direction: column; gap: 8px; flex: 1; }
        .fg-photo-card__body label { display:block; font-size:0.7rem; color: var(--site-muted); letter-spacing:0.04em; font-weight:600; margin-bottom: 0.15rem; }
        .fg-photo-card__body input {
            width: 100%; padding: 0.4rem 0.55rem; border: 2px solid var(--site-border); border-radius: var(--radius-sm);
            font-size: 0.85rem; font-family:'Poppins', sans-serif; box-sizing: border-box;
            background: var(--site-surface-soft); color: var(--site-text);
        }
        .fg-photo-card__body input.bibs {
            border-color: var(--accent-yellow); background: var(--site-surface-soft); font-weight: 600; font-size: 0.9rem;
        }
        .fg-photo-card__title {
            font-size: 0.8rem; color: var(--site-muted); padding-bottom: 6px; border-bottom: 1px dashed var(--site-border);
            word-break: break-all;
        }

        /* Bulk Bar */
        .fg-bulkbar {
            display: none;
            padding: 1rem 1.2rem;
            background: var(--site-surface-soft);
            border: 2px solid var(--accent-yellow);
            border-radius: var(--radius-md);
            margin: 1.25rem 0;
            flex-wrap: wrap; gap: 14px;
            align-items: flex-end;
        }
        .fg-bulkbar.show { display: flex; }
        .fg-bulkbar__title { flex: 1 1 100%; font-weight:700; color: var(--site-heading); display:flex; gap:0.6rem; align-items:center; flex-wrap: wrap; }
        .fg-bulkbar__title strong { color: var(--accent-gold); font-size:1.05rem; }
        .fg-bulkbar__title .btns { margin-left: auto; display: flex; gap: 8px; flex-wrap: wrap; }
        .fg-bulkbar .field { flex: 1 1 170px; display:flex; flex-direction:column; gap:0.2rem; }
        .fg-bulkbar .field label { font-size: 0.72rem; color: var(--site-muted); font-weight: 600; }
        .fg-bulkbar .field input { padding: 0.55rem 0.7rem; border: 2px solid var(--accent-yellow); border-radius: var(--radius-sm); font-family:'Poppins'; font-size:0.9rem; background: var(--site-surface); color: var(--site-text); }

        /* Dropzone */
        .fg-dropzone {
            border: 3px dashed var(--site-border); border-radius: var(--radius-md);
            padding: 2.5rem 1.25rem; text-align: center;
            background: var(--site-surface-soft); transition: all .2s ease; cursor: pointer; color: var(--site-muted);
        }
        .fg-dropzone.dragover { border-color: var(--accent-yellow); background: var(--site-surface); color: var(--site-heading); transform: scale(1.01); }
        .fg-dropzone i { font-size: 2.5rem; color: var(--accent-yellow); margin-bottom: 0.75rem; display:block; }
        .fg-dropzone strong { font-size: 1.05rem; color: var(--site-heading); display: block; margin-bottom: 0.25rem; }
        .fg-dropzone small { color: var(--site-muted); }

        /* Foto Grid */
        .fg-photo-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
            gap: 14px;
            margin-top: 1rem;
        }

        /* Export */
        .fg-export {
            padding: 1.5rem;
            background: var(--site-surface);
            border: 1px solid var(--site-border);
            color: var(--site-text);
            border-radius: var(--radius-md);
        }
        .fg-export .fg-step__header h2 { color: var(--site-heading); }
        .fg-export .fg-step__num { background: linear-gradient(135deg, var(--accent-yellow), var(--accent-gold)); color:#111; }
        .fg-export p { color: var(--site-muted); margin: 0 0 1rem 0; }
        .fg-export .fg-btn {
            background: linear-gradient(135deg, var(--accent-yellow), var(--accent-gold));
            color: #111;
            padding: 0.8rem 1.5rem;
            font-size: 1rem;
            font-weight: 700;
        }
        .fg-export small { color: var(--site-muted); display:block; margin-top: 0.75rem; font-size: 0.78rem; line-height:1.6; }

        /* Erfolg */
        .fg-success {
            display: none;
            margin-top: 1rem;
            padding: 1.25rem;
            background: rgba(30,126,52,0.12); color: var(--a-success);
            border: 1px solid rgba(30,126,52,0.35);
            border-radius: var(--radius-sm);
        }
        .fg-success.show { display: block; }
        .fg-success h3 { margin: 0 0 0.5rem 0; color: var(--a-success); }
        .fg-success ol { margin: 0; padding-left: 1.25rem; line-height: 1.75; }

        /* Info-Box (gelb) */
        .fg-ftp-info {
            padding: 1.25rem; background: var(--site-surface-soft);
            border: 2px dashed var(--accent-yellow); border-radius: var(--radius-md);
            margin-bottom: 1.5rem; color: var(--site-text);
        }
        .fg-ftp-info h3 { margin: 0 0 0.5rem 0; color: var(--site-heading); font-size: 1.05rem; }
        .fg-ftp-info ul { margin: 0; padding-left: 1.25rem; line-height: 1.75; }
        .fg-ftp-info code { background: var(--site-surface); padding: 2px 5px; border-radius: var(--radius-sm); }

        /* ===== ADMIN LIGHTBOX (große Ansicht + Bearbeiten) ===== */
        .admin-lb {
            position: fixed; inset: 0; z-index: 9999;
            background: rgba(0,0,0,0.92);
            display: none; flex-direction: column; align-items: center; justify-content: center;
            padding: 1rem;
        }
        .admin-lb.show { display: flex; }
        .admin-lb__topbar {
            position: absolute; top: 0; left: 0; right: 0;
            display:flex; justify-content: space-between; align-items: center;
            padding: 0.8rem 1.2rem; color: #fff;
            background: rgba(0,0,0,0.4);
        }
        .admin-lb__topbar .title {
            font-weight: 600; font-size: 0.95rem;
            max-width: 60%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .admin-lb__topbar .title small { color: #aaa; margin-left: 0.5rem;}
        .admin-lb__topbar__actions { display:flex; gap: 8px; }
        .admin-lb__btn {
            background: rgba(255,255,255,0.1); border: 1px solid rgba(255,255,255,0.2);
            color: #fff; padding: 0.5rem 0.9rem; border-radius: 6px; cursor:pointer;
            font-family:'Poppins',sans-serif; font-size: 0.85rem;
            transition: all .15s ease;
        }
        .admin-lb__btn:hover { background: rgba(255,193,7,0.25); border-color: var(--accent-yellow); color: var(--accent-yellow);}
        .admin-lb__btn.primary { background: var(--accent-yellow); color:#111; border-color: var(--accent-yellow); font-weight: 700;}
        .admin-lb__btn.primary:hover { background: var(--accent-gold); color:#000;}
        .admin-lb__btn.danger { background: var(--a-danger); border-color: var(--a-danger); color:#fff; font-weight: 700;}
        .admin-lb__btn.danger:hover { background: var(--a-danger-hover); border-color: var(--a-danger-hover); color:#fff;}

        .admin-lb__body {
            display:flex; gap: 1.2rem; max-width: 1600px; width:100%;
            max-height: calc(100vh - 160px); align-items: stretch;
        }
        .admin-lb__imgwrap {
            flex: 1 1 auto; display: flex; align-items: center; justify-content: center;
            background: #000; border-radius: var(--radius-md); overflow: hidden;
            min-height: 400px;
        }
        .admin-lb__imgwrap img { max-width: 100%; max-height: calc(100vh - 160px); object-fit: contain; }
        .admin-lb__sidebar {
            flex: 0 0 360px; background: var(--site-surface); border-radius: var(--radius-md);
            padding: 1.2rem; overflow-y: auto;
            display:flex; flex-direction: column; gap: 14px;
        }
        .admin-lb__sidebar h3 { margin:0 0 0.3rem; font-size: 1.05rem; color: var(--site-heading);}
        .admin-lb__sidebar .nav {
            display:flex; justify-content: space-between; gap: 8px;
            padding-bottom: 10px; border-bottom: 1px solid var(--site-border);
        }
        .admin-lb__sidebar label { display:block; font-size:0.75rem; color: var(--site-muted); letter-spacing:0.03em; font-weight:700; margin-bottom: 0.2rem;}
        .admin-lb__sidebar input, .admin-lb__sidebar textarea {
            width:100%; padding:0.5rem 0.7rem; border: 2px solid var(--site-border); border-radius: var(--radius-sm);
            font-family:'Poppins',sans-serif; font-size:0.9rem; box-sizing:border-box;
            background: var(--site-surface-soft); color: var(--site-text);
        }
        .admin-lb__sidebar textarea { min-height: 70px; resize: vertical; }
        .admin-lb__sidebar input.bibs {
            border-color: var(--accent-yellow); background: var(--site-surface-soft); font-weight: 600;
        }
        .admin-lb__sidebar .hint { font-size: 0.75rem; color: var(--site-muted); line-height: 1.5;}

        .admin-lb__navbtn {
            position: absolute; top: 50%; transform: translateY(-50%);
            background: rgba(0,0,0,0.55); border: 2px solid rgba(255,255,255,0.3);
            color: #fff; width: 48px; height: 48px;
            border-radius: 50%; font-size: 1.3rem; cursor: pointer;
            display:flex; align-items: center; justify-content: center;
            transition: all .15s ease; z-index: 10000;
        }
        .admin-lb__navbtn:hover { background: var(--accent-yellow); color:#111; border-color: var(--accent-yellow); }
        .admin-lb__navbtn.prev { left: 1.5rem;}
        .admin-lb__navbtn.next { right: 1.5rem;}

        /* ---- Startnummern-Modus: Fortschritt + Speicher-Status ---- */
        .admin-lb__progress { margin-top: 0.5rem; }
        .admin-lb__progressbar { height: 8px; background: var(--site-surface-soft); border-radius: var(--radius-pill); overflow: hidden; }
        .admin-lb__progressbar span { display: block; height: 100%; width: 0%; background: linear-gradient(90deg,var(--accent-yellow),var(--accent-gold)); transition: width .25s ease; }
        .admin-lb__progresstext { display: flex; justify-content: space-between; gap: 0.5rem; font-size: 0.75rem; color: var(--site-muted); margin-top: 0.35rem; }
        .admin-lb__savestatus { font-weight: 700; }
        .admin-lb__savestatus.ok { color: var(--a-success); }
        .admin-lb__savestatus.warn { color: var(--a-warn); }

        /* ---- Einstieg in den Startnummern-Modus ---- */
        .fg-bibmode { display: flex; align-items: center; gap: 0.8rem; flex-wrap: wrap; margin: 0.9rem 0 0.2rem; }
        .fg-bibmode__hint { font-size: 0.8rem; color: var(--site-muted); }
        .fg-bibmode__hint kbd, .admin-lb__sidebar .hint kbd {
            background: var(--site-surface-soft); border: 1px solid var(--site-border); border-bottom-width: 2px;
            border-radius: 5px; padding: 1px 6px; font-size: 0.78rem; font-family: inherit; color: var(--site-text);
        }

        /* ---- Automatische Startnummern-Erkennung (offline OCR) ---- */
        .fg-ocrbar {
            display: flex; align-items: center; gap: 0.8rem; flex-wrap: wrap;
            margin: 0.6rem 0 0.2rem; padding: 0.7rem 0.9rem;
            background: var(--site-surface-soft); border: 1px dashed var(--site-border); border-radius: var(--radius-md);
        }
        .fg-ocrbar__toggle { display: flex; align-items: center; gap: 0.5rem; font-size: 0.86rem; font-weight: 600; cursor: pointer; }
        .fg-ocrbar__toggle input { width: 1.05rem; height: 1.05rem; accent-color: var(--accent-yellow); cursor: pointer; }
        .fg-ocrbar__status { font-size: 0.8rem; color: var(--site-muted); margin-left: auto; }
        .fg-bib-auto {
            display: inline-flex; align-items: center; gap: 0.25rem; margin-left: 0.4rem;
            padding: 1px 6px; border-radius: var(--radius-pill);
            background: var(--accent-yellow); color: #111; font-size: 0.64rem; font-weight: 700;
        }
        .fg-photo-card__body input.bibs.is-auto { border-color: var(--accent-yellow); box-shadow: 0 0 0 3px rgba(255, 193, 7, .18); }

        /* ===== UPLOAD / PUBLISH STATUS BOX ===== */
        .fg-publish {
            padding: 1.5rem;
            background: var(--site-surface);
            border: 1px solid var(--site-border);
            color: var(--site-text);
            border-radius: var(--radius-md);
        }
        .fg-publish .fg-step__header h2 { color: var(--site-heading); }
        .fg-publish .fg-step__num { background: linear-gradient(135deg, var(--accent-yellow), var(--accent-gold)); color:#111; }
        .fg-publish p { color: var(--site-muted); margin: 0 0 1rem 0; }
        .fg-publish .fg-btn {
            background: linear-gradient(135deg, var(--accent-yellow), var(--accent-gold));
            color: #111;
            padding: 0.8rem 1.5rem;
            font-size: 1rem;
            font-weight: 700;
        }
        .fg-publish .fg-btn[disabled] { opacity: 0.6; cursor: not-allowed; }
        .fg-publish small { color: var(--site-muted); display:block; margin-top: 0.75rem; font-size: 0.78rem; line-height:1.6; }
        .fg-publish .server-status {
            padding: 0.7rem 0.9rem; background: var(--site-surface-soft);
            border: 1px solid var(--site-border);
            border-radius: var(--radius-sm); margin-bottom: 1rem;
            display:flex; gap: 0.6rem; align-items: center; flex-wrap: wrap;
            font-size: 0.85rem;
        }
        .fg-publish .server-status .dot {
            width: 12px; height: 12px; border-radius: 50%;
            flex: 0 0 12px;
        }
        .fg-publish .server-status .dot.ok { background: var(--a-success); box-shadow: 0 0 0 3px rgba(25,135,84,0.25); }
        .fg-publish .server-status .dot.err { background: var(--a-danger); }
        .fg-publish .server-status .dot.warn { background: var(--accent-yellow); }

        .progress-wrap {
            width:100%; background: var(--site-surface-soft);
            border-radius: var(--radius-pill); overflow: hidden;
            height: 14px; margin-top: 1rem; display: none;
        }
        .progress-wrap.show { display: block; }
        .progress-bar {
            height: 100%; background: linear-gradient(90deg, var(--accent-yellow), var(--accent-gold));
            width: 0%; transition: width .3s ease;
        }
        .progress-text { font-size: 0.8rem; margin-top: 0.4rem; color: var(--site-muted);}

        @media (max-width: 900px) {
            .admin-lb__body { flex-direction: column; }
            .admin-lb__sidebar { flex: 0 0 auto; width:100%; max-height: 45vh; }
            .admin-lb__imgwrap { min-height: 220px; }
            .admin-lb__navbtn { width: 40px; height: 40px; font-size: 1rem; top: auto; bottom: 140px;}
            .admin-lb__navbtn.prev { left: 0.6rem;}
            .admin-lb__navbtn.next { right: 0.6rem;}
        }

        @media (max-width: 600px) {
            .fg-photo-grid { grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); }
            .fg-photo-card__header img { height: 140px; }
        }
    </style>
</head>
<body class="a-admin">

<!-- Admin Topbar -->
<div class="a-topbar">
  <div class="a-topbar__brand"><i class="fa-solid fa-shield-halved"></i> <span>RV Hard <small>· Admin</small></span></div>
  <div class="a-topbar__spacer"></div>
  <a class="a-topbar__link is-active" href="index.php"><i class="fa-solid fa-upload"></i> <span>Hochladen</span></a>
  <a class="a-topbar__link" href="verwalten.php"><i class="fa-solid fa-list-check"></i> <span>Bilder</span></a>
  <a class="a-topbar__link" href="stats.php"><i class="fa-solid fa-chart-simple"></i> <span>Statistik</span></a>
  <a class="a-topbar__link" href="https://rv-hard.at/bilder/admin.php"><i class="fa-solid fa-inbox"></i> <span>Bild-Eingang</span></a>
  <a class="a-topbar__link" href="https://rv-hard.at/cms/"><i class="fa-solid fa-newspaper"></i> <span>Admin</span></a>
  <a class="a-topbar__link" href="https://fotos.rv-hard.at/" target="_blank" rel="noopener"><i class="fa-solid fa-image"></i> <span>Galerie</span></a>
  <button type="button" class="a-topbar__btn" data-theme-toggle title="Hell/Dunkel umschalten" aria-label="Theme umschalten"><i class="fa-solid fa-moon"></i></button>
  <a class="a-topbar__link a-topbar__link--danger" href="?logout=1"
     onclick="if(!confirm('Wirklich abmelden?'))return false"><i class="fa-solid fa-right-from-bracket"></i> <span>Abmelden</span></a>
  <input type="hidden" id="fg-admin-csrf" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
</div>

    <main>
    <section class="fg-container">

        <!-- KONNTE NICHT ANDERS: FILE PROTOKOLL STOPPER! -->
        <div id="proto-warn" style="display:none;padding:1rem 1.25rem;background:rgba(226,0,26,0.1);border:2px solid var(--a-danger);border-radius:var(--radius-md);color:var(--site-text);margin-bottom:1.2rem;line-height:1.55;">
            <h3 style="margin:0 0 0.5rem 0;color:var(--a-danger);"><i class="fa-solid fa-triangle-exclamation"></i> Admin funktioniert hier NICHT!</h3>
            <p style="margin:0 0 0.6rem 0;">
                Du hast diese Seite per <strong>Doppelklick</strong> als <code>file:///C:/Users/...</code> geöffnet.
                Das <strong>geht NICHT</strong> — per file:// lassen sich <strong>keine Bilder auf den Server laden</strong> und auch <strong>keine PHP-Skripte ausführen</strong>.
                Der Browser blockiert das aus Sicherheitsgründen (genau diese Meldung: <em>"Sicherheitsfehler: darf file:/// nicht laden"</em>).
            </p>
            <p style="margin:0 0 0.8rem 0;">
                <strong>Richtig so öffnen (unbedingt):</strong><br>
                <a href="https://rv-hard.at/fotos/admin/" target="_blank" rel="noopener" style="color:var(--a-danger);text-decoration:underline;font-weight:bold;">https://rv-hard.at/fotos/admin/</a>
            </p>
            <p style="margin:0;font-size:0.88rem;color:var(--site-muted);">
                Lokal auf PC zu Hause zum Testen: <code>http://localhost/rv-hard/fotos/admin/</code> oder XAMPP/WAMP starten.
                Bilder hochladen und taggen funktioniert NUR über <code>http://</code> oder <code>https://</code>.
            </p>
        </div>
        <script>
            if (location.protocol === 'file:') {
                document.getElementById('proto-warn').style.display = 'block';
                document.querySelectorAll('.fg-step, .fg-section, .fg-publish-box').forEach(el => {
                    if (!el.id || el.id !== 'proto-warn') el.style.opacity = '0.35';
                });
            }
        </script>

        <!-- KURZER HINWEIS -->
        <div class="fg-ftp-info">
            <i class="fa-solid fa-circle-info" style="color:var(--accent-gold);"></i>
            <strong>So geht's:</strong> Disziplin wählen → Bilder reinziehen → klicken zum Bearbeiten → veröffentlichen.
        </div>

        <!-- 1. EVENT WÄHLEN -->
        <div class="fg-section fg-step">
            <div class="fg-step__header">
                <div class="fg-step__num">1</div>
                <h2>Welches Event möchtest du jetzt bearbeiten?</h2>
            </div>
            <div style="padding: 0.75rem 1rem 1rem; background: var(--site-surface-soft); border-radius: var(--radius-sm); margin-bottom: 1rem; display:flex; align-items:flex-end; gap:0.75rem; flex-wrap:wrap;">
                <div>
                    <label class="fg-label" for="year-select">Jahr</label>
                    <select class="fg-input" id="year-select" style="max-width:240px;">
                        <option value="2026" selected>2026</option>
                    </select>
                </div>
                <button class="fg-btn fg-btn--outline" id="new-event-btn" type="button" style="padding:0.6rem 1rem;">
                    <i class="fa-solid fa-plus"></i> Neues Event erstellen
                </button>
            </div>

            <!-- Formular: eigenes Event anlegen ODER bestehendes bearbeiten -->
            <div class="fg-ne" id="new-event-form" style="display:none;">
                <h3 id="ne-title" style="margin:0 0 0.75rem; font-size:1rem; color:var(--site-heading);">Neues Event anlegen</h3>
                <div class="row">
                    <div>
                        <label class="fg-label" for="ne-name">Name *</label>
                        <input class="fg-input" id="ne-name" type="text" placeholder="z. B. Mountainbike Rennen Bregenzerwald" autocomplete="off">
                    </div>
                    <div>
                        <label class="fg-label" for="ne-date">Datum</label>
                        <input class="fg-input" id="ne-date" type="date">
                    </div>
                    <div>
                        <label class="fg-label" for="ne-location">Ort</label>
                        <input class="fg-input" id="ne-location" type="text" placeholder="z. B. Alberschwende" autocomplete="off">
                    </div>
                    <div>
                        <label class="fg-label" for="ne-distance">Distanz (optional)</label>
                        <input class="fg-input" id="ne-distance" type="text" placeholder="z. B. 45 km · 900 Hm" autocomplete="off">
                    </div>
                    <div>
                        <label class="fg-label" for="ne-subtype">Disziplin/Typ</label>
                        <select class="fg-input" id="ne-subtype">
                            <option value="">Allgemein</option>
                            <option value="bergrennen">Bergrennen</option>
                            <option value="ezf">Einzelzeitfahren</option>
                            <option value="kriterium">Stadtkriterium</option>
                        </select>
                    </div>
                    <div id="ne-year-wrap">
                        <label class="fg-label" for="ne-year">Jahr</label>
                        <input class="fg-input" id="ne-year" type="number" min="2000" max="2100">
                    </div>
                </div>
                <div style="margin-top:0.75rem;">
                    <label class="fg-label" for="ne-desc">Beschreibung (optional)</label>
                    <input class="fg-input" id="ne-desc" type="text" maxlength="300" placeholder="Kurzer Text für die Event-Karte" autocomplete="off">
                </div>
                <p id="ne-hint" style="display:none; margin:0.75rem 0 0; font-size:0.82rem; color:var(--site-muted);">
                    <i class="fa-solid fa-circle-info"></i> Die Event-ID bleibt unverändert – bestehende Links und Fotos bleiben gültig.
                </p>
                <div class="actions">
                    <button class="fg-btn" id="ne-save" type="button"><i class="fa-solid fa-check"></i> Event anlegen</button>
                    <button class="fg-btn fg-btn--outline" id="ne-cancel" type="button">Abbrechen</button>
                </div>
            </div>

            <div id="discipline-grid" class="fg-grid-3"></div>
        </div>

        <!-- 2. BILDER REINZIEHEN -->
        <div class="fg-section fg-step">
            <div class="fg-step__header">
                <div class="fg-step__num">2</div>
                <h2>Bilder per Drag & Drop hier reinziehen (vom FTP / PC-Ordner!)</h2>
            </div>
            <label for="file-input">
                <div id="dropzone" class="fg-dropzone">
                    <i class="fa-solid fa-file-image"></i>
                    <strong>Bilder hier reinziehen oder klicken zum Auswählen</strong>
                    <small>Am besten: GANZEN FTP-Ordner per Explorer auswählen → alle Bilder markieren → reinziehen!</small>
                </div>
            </label>
            <input type="file" id="file-input" multiple accept="image/*" style="display:none;">

            <!-- Bulk Bar -->
            <div id="bulkbar" class="fg-bulkbar">
                <div class="fg-bulkbar__title">
                    <i class="fa-solid fa-layer-group"></i> Massen-Tagging:
                    <strong><span id="sel-count">0</span> Bilder ausgewählt</strong>
                    <div class="btns">
                        <button class="fg-btn fg-btn--outline" id="select-all"><i class="fa-regular fa-square-check"></i> Alle</button>
                        <button class="fg-btn fg-btn--outline" id="select-none"><i class="fa-regular fa-square"></i> Keine</button>
                    </div>
                </div>
                <div class="field">
                    <label>STARTNUMMERN (Komma getrennt!)</label>
                    <input type="text" id="bulk-bib" placeholder="42, 12, 88, 333" autocomplete="off">
                </div>
                <div class="field" style="flex:0 0 auto;">
                    <label>&nbsp;</label>
                    <button class="fg-btn" id="bulk-apply" style="padding:0.6rem 1.2rem;">
                        <i class="fa-solid fa-tags"></i> Anwenden
                    </button>
                </div>
            </div>

            <!-- 🎯 Startnummern-Modus: reiner Tastatur-Workflow (Bild groß + Nummer tippen) -->
            <div class="fg-bibmode">
                <button class="fg-btn" id="bib-mode-btn" type="button">
                    <i class="fa-solid fa-keyboard"></i> Startnummern-Modus starten
                </button>
                <span class="fg-bibmode__hint">
                    Bild groß · Nummer tippen · <kbd>Enter</kbd> speichern &amp; weiter · <kbd>←</kbd> <kbd>→</kbd> blättern
                </span>
            </div>

            <!-- 🤖 Automatische Startnummern-Erkennung (offline OCR, kostenlos) -->
            <div class="fg-ocrbar">
                <label class="fg-ocrbar__toggle" for="ocr-enable">
                    <input type="checkbox" id="ocr-enable" checked>
                    <span><i class="fa-solid fa-wand-magic-sparkles"></i> Startnummern beim Hochladen automatisch erkennen (OCR, offline)</span>
                </label>
                <button class="fg-btn fg-btn--outline" id="ocr-selected" type="button">
                    <i class="fa-solid fa-magnifying-glass"></i> Für ausgewählte erkennen
                </button>
                <button class="fg-btn fg-btn--outline" id="ocr-stop" type="button" style="display:none;">
                    <i class="fa-solid fa-stop"></i> Stoppen
                </button>
                <span class="fg-ocrbar__status" id="ocr-status"></span>
            </div>

            <div id="photo-grid" class="fg-photo-grid"></div>
            <div id="empty-msg" class="fg-empty" style="margin-top:1rem;">
                <strong>Keine Bilder geladen.</strong><br>Bilder hier reinziehen!
            </div>
        </div>

        <!-- 3. VERÖFFENTLICHEN -->
        <div class="fg-publish fg-step">
            <div class="fg-step__header">
                <div class="fg-step__num">3</div>
                <h2 style="margin:0;color:var(--site-heading);">Veröffentlichen</h2>
            </div>

            <div class="server-status" id="server-status">
                <div class="dot" id="server-dot"></div>
                <div id="server-msg">Prüfe Server…</div>
            </div>

            <button id="publish-btn" class="fg-btn" disabled>
                <i class="fa-solid fa-cloud-arrow-up"></i> Auf Server speichern &amp; veröffentlichen
            </button>
            <small>
                Bilder + events.json gehen direkt auf den Server und sind sofort öffentlich sichtbar.
            </small>

            <div class="progress-wrap" id="progress-wrap">
                <div class="progress-bar" id="progress-bar"></div>
            </div>
            <div class="progress-text" id="progress-text" style="display:none;"></div>

            <div id="success-msg" class="fg-success" style="display:none;">
                <h3><i class="fa-solid fa-circle-check"></i> Fertig!</h3>
                <ol>
                    <li>Bilder gespeichert</li>
                    <li>Galerie ist jetzt öffentlich sichtbar: <a id="success-link" style="font-weight:700;" href="../index.html" target="_blank">Galerie öffnen →</a></li>
                </ol>
            </div>
        </div>

    </section>
    </main>

    <!-- ===== ADMIN LIGHTBOX (große Bildansicht) ===== -->
    <div id="admin-lightbox" class="admin-lb" role="dialog" aria-modal="true">
        <div class="admin-lb__topbar">
            <div class="title">
                <i class="fa-solid fa-image" style="color:var(--accent-yellow);"></i>
                <span id="lb-filename">Bildname</span>
                <small id="lb-position"></small>
            </div>
            <div class="admin-lb__topbar__actions">
                <button class="admin-lb__btn" id="lb-prev-top"><i class="fa-solid fa-arrow-left"></i> Zurück</button>
                <button class="admin-lb__btn primary" id="lb-save-top">
                    <i class="fa-solid fa-floppy-disk"></i> Speichern & Weiter
                </button>
                <button class="admin-lb__btn" id="lb-close" title="Schließen (ESC)">
                    <i class="fa-solid fa-xmark"></i> Schließen
                </button>
            </div>
        </div>

        <button class="admin-lb__navbtn prev" id="lb-prev" title="Vorheriges (←)">
            <i class="fa-solid fa-chevron-left"></i>
        </button>
        <button class="admin-lb__navbtn next" id="lb-next" title="Nächstes (→)">
            <i class="fa-solid fa-chevron-right"></i>
        </button>

        <div class="admin-lb__body">
            <div class="admin-lb__imgwrap">
                <img id="lb-img" src="" alt="Vorschau">
            </div>
            <div class="admin-lb__sidebar">
                <h3><i class="fa-solid fa-tags" style="color:var(--accent-gold);"></i> Bild bearbeiten</h3>
                <div>
                    <label>STARTNUMMER ODER KATEGORIE</label>
                    <input type="text" id="lb-bib" class="bibs" placeholder="42, 12 oder U7-U9" autocomplete="off">
                </div>

                <div style="display:flex; gap:8px; padding-top:4px;">
                    <button class="admin-lb__btn" id="lb-copy-bib" style="flex:1;">
                        <i class="fa-solid fa-copy"></i> Kopieren
                    </button>
                    <button class="admin-lb__btn primary" id="lb-save-sidebar" style="flex:2;">
                        <i class="fa-solid fa-floppy-disk"></i> Speichern &amp; Weiter
                    </button>
                </div>
                <div style="padding-top:4px;">
                    <button class="admin-lb__btn danger" id="lb-delete" style="width:100%;">
                        <i class="fa-solid fa-trash"></i> Bild löschen
                    </button>
                </div>
                <div class="admin-lb__progress">
                    <div class="admin-lb__progressbar"><span id="lb-progress-fill"></span></div>
                    <div class="admin-lb__progresstext">
                        <span id="lb-progress-text">0 / 0 getaggt</span>
                        <span id="lb-savestatus" class="admin-lb__savestatus"></span>
                    </div>
                </div>
                <div class="hint" style="margin-top:0;">
                    <kbd>Enter</kbd> speichern &amp; weiter · <kbd>←</kbd> <kbd>→</kbd> blättern · <kbd>Entf</kbd> löschen · <kbd>ESC</kbd> schließen
                </div>
            </div>
        </div>
    </div>

    <!-- Offline OCR-Modul für Startnummern (Tesseract.js wird erst bei Bedarf nachgeladen) -->
    <script src="../assets/bib-ocr.js?v=20261202a"></script>

    <script>
    /* ============================================================
     *  SBS GALERIE ADMIN – V3.2
     *  Upload im Tab → Startnummern → Publish-Button → automatisch!
     *  (Alter V3.1 Code mit FTP / JSON-Download siehe unten ausgeklammert)
     * ============================================================ */

    /* ========== [ARCHIVIERT V3.1] ALT: JSON-DOWNLOAD + FTP UPLOAD
     *          Nicht mehr benötigt – jetzt alles über upload.php!
     * ------------------------------------------------------------------
     *  $exportBtn.addEventListener('click', async () => { ... });
     *  Ablauf alt: Browser → events.json runterladen → FTP uploaden
     *  Ablauf neu: Publish Button → upload.php macht alles automatisch
     * ------------------------------------------------------------------
     *  (Kompletter alter Code in project_memory / Git history)
     * ========== [ENDE ARCHIVIERT V3.1] */

    /* ===== DATEN: 3 DISZIPLINEN PRO JAHR ===== */
    const DISCS = [
        { key: 'bergrennen-wolfurt-buch', name: 'Bergrennen Wolfurt → Buch', short: 'Bergrennen Wolfurt-Buch', cat: 'BERGRENNEN', icon: 'fa-mountain-sun',
          location: 'Wolfurt → Buch', distance: '12,8 km · 690 Hm', desc: 'Bergrennen Wolfurt nach Buch. Suche nach deiner Startnummer!' },
        { key: 'kriterium-kammgarn-hard', name: 'Kriterium Kammgarn Hard', short: 'Kriterium Kammgarn Hard', cat: 'KRITERIUM', icon: 'fa-flag-checkered',
          location: 'Kammgarn Areal, Hard', distance: '50 Runden · 75 km', desc: 'Stadtkurs Kriterium in Hard am Kammgarn-Gelände. Suche nach deiner Startnummer!' },
        { key: 'ezf-rohrspitz-fussach', name: 'Einzelzeitfahren Rohrspitz Fußach', short: 'EZF Rohrspitz Fußach', cat: 'EZF', icon: 'fa-stopwatch',
          location: 'Rohrspitz, Fußach (Bodensee)', distance: '9,2 km · 45 Hm', desc: 'Einzelzeitfahren entlang des Bodensees in Fußach. Suche nach deiner Startnummer!' }
    ];

    let currentEventId = '';
    let uploadedPhotos = []; /* [{ id, file, previewUrl, filename, bibNumbers, _selected }] */
    let _objectUrls = new Set(); /* Tracking für URL.revokeObjectURL (Memory Leak verhindern!) — NUR Blob: URLs! */
    let idCounter = 0;
    let lbCurrentIndex = -1;
    let lbCurrentList = [];
    let _fgEventsCachePromise = null; /* events.json Cache-Promise → nur 1x laden */

    /* ===== Helper: Server events.json 1x laden (für bestehende Fotos!) ===== */
    function fgLoadEventsJson() {
        if (_fgEventsCachePromise) return _fgEventsCachePromise;
        _fgEventsCachePromise = (async () => {
            try {
                const r = await fetch('../data/events.json?_=' + Date.now(), { cache: 'no-store' });
                if (!r.ok) return [];
                const raw = await r.json();
                if (!Array.isArray(raw)) return [];
                return raw.filter(e => e && !e._schemaVersion);
            } catch (e) { console.warn('[Admin] events.json konnte nicht geladen werden:', e); return []; }
        })();
        return _fgEventsCachePromise;
    }
    function basename(path) { return String(path||'').split(/[\\/]/).filter(Boolean).pop() || String(path||''); }

    /* ============ SAUBERER MEMORY CLEANUP (Page Hide / Unload) ============ */
    const _revokeAll = () => {
        try {
            _objectUrls.forEach(u => { if (String(u).startsWith('blob:')) URL.revokeObjectURL(u); });
            _objectUrls.clear();
            uploadedPhotos.forEach(p => {
                if (p.previewUrl && String(p.previewUrl).startsWith('blob:')) {
                    try { URL.revokeObjectURL(p.previewUrl); } catch(e){}
                }
            });
        } catch(e){}
    };
    window.addEventListener('pagehide', _revokeAll);
    window.addEventListener('beforeunload', _revokeAll);

    /* ===== EVENT WAHL ===== */
    const $yearSel = document.getElementById('year-select');
    const $grid = document.getElementById('discipline-grid');

    function eventIdFor(year, key) { return `sbs-${year}-${key}`; }
    function folderFor(year, key) { return `sbs-${year}-${key}`; }

    const SUBTYPE_ICON = { bergrennen: 'fa-mountain-sun', ezf: 'fa-stopwatch', kriterium: 'fa-flag-checkered' };

    let serverEventsById = {};   /* id → Event-Objekt aus events.json */
    let _pickerItems = [];       /* aktuelle Auswahl-Liste (Standard + eigene Events) */
    let _busyEvent = false;      /* verhindert Doppel-Klicks beim Anlegen/Toggeln */
    let _editEventId = null;     /* null = neues Event, sonst ID des Events, das gerade bearbeitet wird */

    function fgEsc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }

    /* Server-Events (events.json) NEU einlesen */
    async function fgRefreshServerEvents() {
        _fgEventsCachePromise = null;
        const events = await fgLoadEventsJson();
        serverEventsById = {};
        (events || []).forEach(ev => { if (ev && ev.id) serverEventsById[String(ev.id)] = ev; });
    }

    /* Jahres-Dropdown mit allen vorhandenen Jahren füllen */
    function fgSyncYearOptions(prefer) {
        const cur = prefer || $yearSel.value || String(new Date().getFullYear());
        const years = new Set();
        Array.from($yearSel.options).forEach(o => years.add(o.value));
        Object.values(serverEventsById).forEach(ev => {
            const y = String(ev.parentId || ev.id || '').match(/20\d{2}/)?.[0];
            if (y) years.add(y);
        });
        years.add(cur);
        const sorted = Array.from(years).filter(Boolean).sort((a, b) => String(b).localeCompare(String(a)));
        $yearSel.innerHTML = sorted.map(y => `<option value="${y}"${y === cur ? ' selected' : ''}>${y}</option>`).join('');
    }

    /* Auswahlliste bauen: Server-Events des Jahres + noch nicht angelegte Standard-Disziplinen */
    function buildPickerItems() {
        const year = String($yearSel.value);
        const items = [];
        const seen = new Set();
        const discByKey = {};
        DISCS.forEach(d => { discByKey[d.key] = d; });

        Object.values(serverEventsById).forEach(ev => {
            const y = String(ev.parentId || ev.id || '').match(/20\d{2}/)?.[0] || '';
            if (y !== year) return;
            const key = String(ev.slug || ev.id).replace(/^sbs-\d{4}-/, '');
            const d = discByKey[key];
            seen.add(String(ev.id));
            items.push({
                id: String(ev.id), key: key, folder: ev.folder || ev.id,
                custom: !!ev.custom, hidden: !!ev.hidden,
                name: ev.name || ev.shortName || ev.id,
                short: ev.shortName || ev.name || ev.id,
                cat: d ? d.cat : (ev.custom ? 'EVENT' : 'SBS'),
                icon: d ? d.icon : (SUBTYPE_ICON[ev.subtype] || 'fa-camera-retro'),
                location: ev.location || '', distance: ev.distance || '',
                desc: ev.description || '',
                serverPhotos: Array.isArray(ev.photos) ? ev.photos.length : 0,
                onServer: true
            });
        });
        DISCS.forEach(d => {
            const id = eventIdFor(year, d.key);
            if (seen.has(id)) return;
            items.push({
                id: id, key: d.key, folder: folderFor(year, d.key),
                custom: false, hidden: false, name: d.name, short: d.short,
                cat: d.cat, icon: d.icon, location: d.location,
                distance: d.distance, desc: d.desc, serverPhotos: 0, onServer: false
            });
        });
        return items;
    }

    function renderEvents() {
        _pickerItems = buildPickerItems();
        $grid.innerHTML = _pickerItems.map(it => {
            const active = (it.id === currentEventId) ? 'active' : '';
            const hidden = it.hidden;
            const toggleBtn = it.onServer
                ? `<button class="hidebtn ${hidden ? 'on' : ''}" data-hide="${fgEsc(it.id)}" data-hidden="${hidden ? 1 : 0}" title="${hidden ? 'Einblenden' : 'Ausblenden'}"><i class="fa-solid ${hidden ? 'fa-eye-slash' : 'fa-eye'}"></i></button>`
                : '';
            const badge = hidden ? '<span class="hiddenbadge">AUSGEBLENDET</span>' : '';
            const loaded = uploadedPhotos.filter(p => p._event === it.id).length;
            const countLabel = it.onServer
                ? `${it.serverPhotos || 0} Bilder im Event`
                : `${loaded} Bilder geladen`;
            return `
                <div class="fg-event-pick ${active} ${hidden ? 'is-hidden' : ''}" data-id="${fgEsc(it.id)}">
                    ${toggleBtn}
                    <span class="cat">${it.cat}</span>${badge}
                    <h3><i class="fa-solid ${it.icon}" style="color:var(--accent-gold);"></i> ${fgEsc(it.short)}</h3>
                    ${it.location ? `<small>${fgEsc(it.location)}</small>` : ''}
                    <small style="color:var(--site-muted); display:block;"><i class="fa-solid fa-folder"></i> Ordner: ${fgEsc(it.folder)}</small>
                    <div class="count"><i class="fa-regular fa-image"></i> ${countLabel}</div>
                    ${it.onServer ? `<div class="pickactions">
                        ${(it.serverPhotos > 0) ? `<a class="managebtn" href="verwalten.php?event=${encodeURIComponent(it.id)}" title="Bilder dieses Events löschen oder bearbeiten"><i class="fa-solid fa-list-check"></i> Bilder</a>` : ''}
                        <button class="iconbtn editbtn" type="button" data-edit="${fgEsc(it.id)}" title="Event-Angaben bearbeiten"><i class="fa-solid fa-pen"></i> Bearbeiten</button>
                        <button class="iconbtn danger delbtn" type="button" data-del="${fgEsc(it.id)}" title="Event löschen"><i class="fa-solid fa-trash"></i></button>
                    </div>` : ''}
                </div>
            `;
        }).join('');
        $grid.querySelectorAll('.fg-event-pick').forEach(el => {
            el.addEventListener('click', async (ev) => {
                if (ev.target.closest('button, a')) return; /* Buttons/Links nicht als Auswahl werten */
                currentEventId = el.getAttribute('data-id');
                renderEvents();
                renderPhotos();
                updatePublishBtn();
            });
        });
        $grid.querySelectorAll('.editbtn').forEach(btn => {
            btn.addEventListener('click', () => fgOpenEditForm(btn.getAttribute('data-edit')));
        });
        $grid.querySelectorAll('.delbtn').forEach(btn => {
            btn.addEventListener('click', () => fgDeleteEvent(btn.getAttribute('data-del')));
        });
        $grid.querySelectorAll('.hidebtn').forEach(btn => {
            btn.addEventListener('click', async (ev) => {
                ev.preventDefault(); ev.stopPropagation();
                if (_busyEvent) return;
                _busyEvent = true;
                await fgSetEventHidden(btn.getAttribute('data-hide'), btn.getAttribute('data-hidden') !== '1');
                _busyEvent = false;
            });
        });
        if (!currentEventId || !_pickerItems.some(i => i.id === currentEventId)) {
            const first = $grid.querySelector('.fg-event-pick');
            if (first) first.click();
        }
    }

    /* Event ein-/ausblenden (hidden-Flag in events.json) */
    async function fgSetEventHidden(eventId, hidden) {
        try {
            const res = await fetch('event_admin.php', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'set_hidden', csrf: fgAdminCsrf(), eventId: eventId, hidden: hidden ? 1 : 0 })
            });
            const j = await res.json().catch(() => ({ ok: false }));
            if (!j || !j.ok) { alert('Fehlgeschlagen:\n' + ((j && j.message) || 'Unbekannter Fehler')); return; }
            await fgRefreshServerEvents();
            renderEvents();
        } catch (e) { alert('Netzwerkfehler: ' + (e.message || e)); }
    }

    /* Neues Event anlegen */
    async function fgCreateEvent() {
        const name = (document.getElementById('ne-name').value || '').trim();
        if (name.length < 2) { alert('Bitte einen Namen eintragen.'); return; }
        const btn = document.getElementById('ne-save');
        if (_busyEvent) return;
        _busyEvent = true;
        const old = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Wird angelegt…';
        try {
            const res = await fetch('event_admin.php', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'create', csrf: fgAdminCsrf(), name: name,
                    year: (document.getElementById('ne-year').value || $yearSel.value || '').trim(),
                    date: document.getElementById('ne-date').value || '',
                    location: document.getElementById('ne-location').value || '',
                    distance: document.getElementById('ne-distance').value || '',
                    description: document.getElementById('ne-desc').value || '',
                    subtype: document.getElementById('ne-subtype').value || ''
                })
            });
            const j = await res.json().catch(() => ({ ok: false }));
            if (!j || !j.ok) { alert('Anlegen fehlgeschlagen:\n' + ((j && j.message) || 'Unbekannter Fehler')); return; }
            await fgRefreshServerEvents();
            const newId = String(j.event.id);
            const newYear = String(newId).match(/20\d{2}/)?.[0] || $yearSel.value;
            fgSyncYearOptions(newYear);
            $yearSel.value = newYear;
            currentEventId = newId;
            document.getElementById('new-event-form').style.display = 'none';
            ['ne-name','ne-date','ne-location','ne-distance','ne-desc'].forEach(id => { const el = document.getElementById(id); if (el) el.value = ''; });
            renderEvents();
            renderPhotos();
            updatePublishBtn();
        } catch (e) {
            alert('Netzwerkfehler: ' + (e.message || e));
        } finally {
            _busyEvent = false;
            btn.disabled = false;
            btn.innerHTML = old;
        }
    }

    /* Formular in den "Neues Event"-Grundzustand zurücksetzen */
    function fgResetEventForm() {
        _editEventId = null;
        const title = document.getElementById('ne-title');
        if (title) title.textContent = 'Neues Event anlegen';
        const yWrap = document.getElementById('ne-year-wrap');
        if (yWrap) yWrap.style.display = '';
        const hint = document.getElementById('ne-hint');
        if (hint) hint.style.display = 'none';
        const btn = document.getElementById('ne-save');
        if (btn) btn.innerHTML = '<i class="fa-solid fa-check"></i> Event anlegen';
    }

    /* Bestehendes Event ins Formular laden (Bearbeiten) */
    function fgOpenEditForm(eventId) {
        const ev = serverEventsById[String(eventId)];
        if (!ev) { alert('Event nicht gefunden.'); return; }
        _editEventId = String(eventId);

        const title = document.getElementById('ne-title');
        if (title) title.textContent = 'Event bearbeiten';
        document.getElementById('ne-name').value     = ev.name || ev.shortName || '';
        document.getElementById('ne-date').value     = String(ev.date || '').slice(0, 10);
        document.getElementById('ne-location').value = ev.location || '';
        document.getElementById('ne-distance').value = ev.distance || '';
        document.getElementById('ne-desc').value     = ev.description || '';
        document.getElementById('ne-subtype').value  = ev.subtype || '';

        /* Jahr/ID beim Bearbeiten nicht anbieten und nicht ändern */
        const yWrap = document.getElementById('ne-year-wrap');
        if (yWrap) yWrap.style.display = 'none';
        const hint = document.getElementById('ne-hint');
        if (hint) hint.style.display = 'block';
        const btn = document.getElementById('ne-save');
        if (btn) btn.innerHTML = '<i class="fa-solid fa-check"></i> Speichern';

        const form = document.getElementById('new-event-form');
        form.style.display = 'block';
        form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        const n = document.getElementById('ne-name');
        if (n) n.focus();
    }

    /* Speichern-Button: neu anlegen ODER bestehendes aktualisieren */
    function fgSaveEvent() {
        if (_editEventId) return fgUpdateEvent(_editEventId);
        return fgCreateEvent();
    }

    /* Bestehendes Event speichern */
    async function fgUpdateEvent(eventId) {
        const name = (document.getElementById('ne-name').value || '').trim();
        if (name.length < 2) { alert('Bitte einen Namen eintragen.'); return; }
        const btn = document.getElementById('ne-save');
        if (_busyEvent) return;
        _busyEvent = true;
        const old = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Wird gespeichert…';
        try {
            const res = await fetch('event_admin.php', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'update', csrf: fgAdminCsrf(), eventId: String(eventId),
                    name: name,
                    date: document.getElementById('ne-date').value || '',
                    location: document.getElementById('ne-location').value || '',
                    distance: document.getElementById('ne-distance').value || '',
                    description: document.getElementById('ne-desc').value || '',
                    subtype: document.getElementById('ne-subtype').value || ''
                })
            });
            const j = await res.json().catch(() => ({ ok: false }));
            if (!j || !j.ok) { alert('Speichern fehlgeschlagen:\n' + ((j && j.message) || 'Unbekannter Fehler')); return; }
            await fgRefreshServerEvents();
            document.getElementById('new-event-form').style.display = 'none';
            fgResetEventForm();
            renderEvents();
            renderPhotos();
            updatePublishBtn();
        } catch (e) {
            alert('Netzwerkfehler: ' + (e.message || e));
        } finally {
            _busyEvent = false;
            btn.disabled = false;
            btn.innerHTML = old;
        }
    }

    /* Bestehendes Event löschen (optional samt Bilddateien) */
    async function fgDeleteEvent(eventId) {
        const ev = serverEventsById[String(eventId)] || {};
        const label = ev.name || ev.shortName || eventId;
        const photoCount = Array.isArray(ev.photos) ? ev.photos.length : 0;

        let msg = 'Event "' + label + '" wirklich löschen?';
        if (photoCount > 0) msg += '\n\nZu diesem Event gehören ' + photoCount + ' Bilder.';
        if (!confirm(msg)) return;

        let deleteFiles = false;
        if (photoCount > 0) {
            deleteFiles = confirm(
                'Sollen auch die ' + photoCount + ' Bilddateien (Original + Vorschauen) vom Server gelöscht werden?\n\n' +
                'OK  = Bilder endgültig mitlöschen\n' +
                'Abbrechen = nur das Event entfernen, Dateien bleiben liegen'
            );
        }

        if (_busyEvent) return;
        _busyEvent = true;
        try {
            const res = await fetch('event_admin.php', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', csrf: fgAdminCsrf(), eventId: String(eventId), deleteFiles: deleteFiles ? 1 : 0 })
            });
            const j = await res.json().catch(() => ({ ok: false }));
            if (!j || !j.ok) { alert('Löschen fehlgeschlagen:\n' + ((j && j.message) || 'Unbekannter Fehler')); return; }
            if (String(currentEventId) === String(eventId)) currentEventId = '';
            await fgRefreshServerEvents();
            fgSyncYearOptions();
            renderEvents();
            renderPhotos();
            updatePublishBtn();
        } catch (e) {
            alert('Netzwerkfehler: ' + (e.message || e));
        } finally {
            _busyEvent = false;
        }
    }

    /* Formular ein-/ausblenden + Jahr vorbelegen */
    (function initNewEventForm() {
        const form = document.getElementById('new-event-form');
        const btnOpen = document.getElementById('new-event-btn');
        if (!form || !btnOpen) return;
        const toggle = (show) => {
            form.style.display = show ? 'block' : 'none';
            if (show) {
                const y = document.getElementById('ne-year');
                if (y && !y.value) y.value = $yearSel.value || String(new Date().getFullYear());
                const n = document.getElementById('ne-name');
                if (n) n.focus();
            }
        };
        btnOpen.addEventListener('click', () => {
            const show = (form.style.display === 'none');
            if (show) fgResetEventForm();
            toggle(show);
        });
        document.getElementById('ne-cancel').addEventListener('click', () => { toggle(false); fgResetEventForm(); });
        document.getElementById('ne-save').addEventListener('click', fgSaveEvent);
        document.getElementById('ne-name').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); fgSaveEvent(); } });
    })();

    $yearSel.addEventListener('change', renderEvents);
    /* Load: events.json laden, dann Auswahl rendern */
    (async () => {
        await fgRefreshServerEvents();
        fgSyncYearOptions();
        renderEvents();
    })();

    /* ===== BILDER REINZIEHEN — OHNE FileReader! (100x schneller + wenig RAM) ===== */
    const $drop = document.getElementById('dropzone');
    const $fileInput = document.getElementById('file-input');
    ['dragenter','dragover'].forEach(ev => $drop.addEventListener(ev, e => { e.preventDefault(); $drop.classList.add('dragover'); }));
    ['dragleave','drop'].forEach(ev => $drop.addEventListener(ev, e => { e.preventDefault(); $drop.classList.remove('dragover'); }));
    $drop.addEventListener('drop', e => addFiles([...e.dataTransfer.files].filter(f => f.type.startsWith('image/'))));
    $fileInput.addEventListener('change', e => addFiles([...e.target.files].filter(f => f.type.startsWith('image/'))));

    function addFiles(files) {
        if (!files || files.length === 0) return;
        if (!currentEventId) { alert('Bitte zuerst ein Event auswählen!'); return; }
        let added = 0;
        const addedPhotos = [];
        for (const file of files) {
            try {
                const url = URL.createObjectURL(file);
                _objectUrls.add(url);
                const photo = {
                    id: `p${++idCounter}`, _event: currentEventId,
                    file, previewUrl: url, filename: file.name,
                    bibNumbers: [], _selected: true
                };
                uploadedPhotos.push(photo);
                addedPhotos.push(photo);
                added++;
            } catch(e) { console.warn('Bild konnte nicht geladen werden:', file.name, e); }
        }
        $fileInput.value = '';
        if (added > 0) {
            renderPhotos();
            document.getElementById('photo-grid').scrollIntoView({ behavior: 'smooth', block: 'start' });
            /* 🤖 Automatische Startnummern-Erkennung (nur wenn in der OCR-Leiste aktiviert) */
            fgOcrEnqueue(addedPhotos);
        }
    }

    /* ===== RENDER: PHOTO GRID — PERFORMANCE OPTIMIERT ===== */
    const $pg = document.getElementById('photo-grid');
    const $empty = document.getElementById('empty-msg');
    const $bulk = document.getElementById('bulkbar');
    const $selCount = document.getElementById('sel-count');
    const $publishBtn = document.getElementById('publish-btn');

    function parseBibs(s) {
        return String(s||'').split(/[\s,\/;]+/).map(x => x.replace(/^#/,'').trim()).filter(Boolean)
            .map(x => isNaN(Number(x)) ? x : Number(x));
    }
    function parseList(s) { return String(s||'').split(/[,;]+/).map(x => x.trim()).filter(Boolean); }
    function getCurrentPhotoList() { return uploadedPhotos.filter(p => p._event === currentEventId); }

    /* Ein einzelnes Foto-Karten HTML erzeugen (wird von beiden Render Pfaden genutzt) */
    function _photoCardHTML(p) {
        const bibStr = (p.bibNumbers||[]).join(', ');
        /* Badge: Startnummern mit # , Kategorien (z. B. U7-U9) ohne # */
        const bibBadge = (p.bibNumbers||[]).map(b => /^\d+$/.test(String(b).trim()) ? '#' + b : b).join(' ');
        const sel = p._selected ? 'selected' : '';
        const hasBibs = (p.bibNumbers||[]).length > 0;
        const isAuto = hasBibs && p._autoBib === true;
        const autoBadge = isAuto ? `<span class="fg-bib-auto" title="Automatisch per OCR erkannt – bitte prüfen!"><i class="fa-solid fa-wand-magic-sparkles"></i> auto</span>` : '';
        return `
            <div class="fg-photo-card ${sel}" data-id="${p.id}" style="contain: layout paint style;">
                <div class="fg-photo-card__header js-lb-open" style="cursor: zoom-in;" title="öffnen + bearbeiten" data-id="${p.id}">
                    <input type="checkbox" class="fg-photo-card__select" ${p._selected?'checked':''} onclick="event.stopPropagation();">
                    <button class="fg-photo-card__del js-del" data-id="${p.id}" title="Bild löschen (Original + Vorschau + Display)" onclick="event.stopPropagation();"><i class="fa-solid fa-trash"></i></button>
                    <img src="${p.previewUrl}" alt="${p.filename}" loading="lazy" decoding="async" fetchpriority="auto" style="pointer-events:none; width:100%;">
                    ${hasBibs ? `<div style="position:absolute;bottom:6px;left:6px;background:var(--accent-yellow);color:#111;padding:3px 7px;border-radius:var(--radius-sm);font-size:0.72rem;font-weight:700;">${bibBadge}</div>` : ''}
                    <div style="position:absolute;bottom:6px;right:6px;background:rgba(0,0,0,0.7);color:#fff;padding:3px 7px;border-radius:var(--radius-sm);font-size:0.72rem;font-weight:600;"><i class="fa-solid fa-expand"></i> öffnen</div>
                </div>
                <div class="fg-photo-card__body">
                    <div class="fg-photo-card__title"><i class="fa-regular fa-file-image"></i> ${p.filename}</div>
                    <div>
                        <label>STARTNUMMER / KATEGORIE${autoBadge}</label>
                        <input type="text" class="bibs js-bib${isAuto ? ' is-auto' : ''}" placeholder="42, 12 oder U7-U9" value="${bibStr}" data-id="${p.id}" autocomplete="off">
                    </div>
                </div>
            </div>
        `;
    }

    /* KOMPLETTES Grid NEU rendern (nur bei Event-Wechsel / Erstladen / Bulk-Massen-Änderung!) */
    function renderPhotos() {
        const list = getCurrentPhotoList();
        $empty.style.display = list.length ? 'none' : 'block';
        if (list.length === 0) { $pg.innerHTML = ''; wireCardEvents(); updateBulk(); updatePublishBtn(); return; }
        /* Schnell: Ein großes innerHTML statt N Manipulationen */
        $pg.innerHTML = list.map(_photoCardHTML).join('');
        wireCardEvents();
        updateBulk();
        updatePublishBtn();
        renderEvents();
    }

    /* NUR EINE einzelne Karte NEU rendern (für einzelne Änderungen → 100x schneller!) */
    function updatePhotoCard(photoId) {
        const p = uploadedPhotos.find(x => x.id === photoId);
        if (!p) return;
        const node = $pg.querySelector(`.fg-photo-card[data-id="${photoId}"]`);
        if (!node) { /* Karte existiert noch nicht (z.B. anderes Event) */ return; }
        const replacement = document.createElement('div');
        replacement.innerHTML = _photoCardHTML(p);
        const newCard = replacement.firstElementChild;
        node.replaceWith(newCard);
        wireSingleCardEvents(newCard);
    }

    /* ===== FOTO LÖSCHEN =====
     * Server-Fotos: löscht events.json-Eintrag + Original + Thumbnail + Display-Datei.
     * Neu gezogene (noch nicht hochgeladene) Fotos: nur aus der Liste entfernen. */
    async function fgDeletePhoto(photoId) {
        const p = uploadedPhotos.find(x => x.id === photoId);
        if (!p) return false;
        const label = p.filename || 'Bild';
        if (p.src) {
            const okDel = confirm(`„${label}" endgültig vom Server löschen?\n\nEntfernt werden: Original, Vorschau (Thumbnail) und Display-Version.`);
            if (!okDel) return false;
            try {
                const res = await fetch('delete_photo.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        csrf: fgAdminCsrf(),
                        eventId: p._event,
                        filename: basename(p.src || p.filename)
                    })
                });
                const data = await res.json().catch(() => ({ ok: false }));
                if (!data || !data.ok) {
                    alert('Löschen fehlgeschlagen:\n' + ((data && data.message) || 'Unbekannter Fehler'));
                    return false;
                }
            } catch (e) {
                alert('Netzwerkfehler beim Löschen: ' + (e.message || e));
                return false;
            }
        } else {
            if (!confirm(`„${label}" aus der Liste entfernen? (noch nicht hochgeladen)`)) return false;
        }
        const idx = uploadedPhotos.findIndex(x => x.id === photoId);
        if (idx !== -1) uploadedPhotos.splice(idx, 1);
        try { await fgRefreshServerEvents(); } catch (e) {} /* events.json + Kachel-Zähler aktualisieren */
        return true;
    }
    async function fgDeletePhotoFromCard(photoId) {
        if (await fgDeletePhoto(photoId)) {
            renderPhotos(); updateBulk(); updatePublishBtn(); renderEvents();
        }
    }

    /* Alle Cards im Grid mit Event-Listenern versehen (einmal nach großem Re-Render) */
    function wireCardEvents() {
        /* Checkboxen: KEIN renderPhotos() mehr — nur toggeln + bulk update */
        $pg.querySelectorAll('.fg-photo-card__select').forEach(cb => {
            cb.addEventListener('change', e => {
                const card = e.target.closest('.fg-photo-card');
                const id = card.getAttribute('data-id');
                const p = uploadedPhotos.find(x => x.id === id);
                if (!p) return;
                p._selected = !!cb.checked;
                card.classList.toggle('selected', p._selected);
                updateBulk();
            });
        });
        /* Lightbox Open */
        $pg.querySelectorAll('.js-lb-open').forEach(el => {
            el.addEventListener('click', e => {
                e.preventDefault(); e.stopPropagation();
                lbOpenById(el.getAttribute('data-id'));
            });
        });
        /* Bib-Feld Inline-Change: KEIN renderPhotos() mehr, nur updatePhotoCard() */
        $pg.querySelectorAll('.js-bib').forEach(i => i.addEventListener('change', e => {
            const id = e.target.getAttribute('data-id');
            const p = uploadedPhotos.find(x => x.id === id);
            if (p) { p.bibNumbers = parseBibs(e.target.value); p._autoBib = false; updatePhotoCard(id); }
            updateBulk();
        }));
        /* Löschen (1 Klick) */
        $pg.querySelectorAll('.js-del').forEach(btn => {
            btn.addEventListener('click', e => {
                e.preventDefault(); e.stopPropagation();
                fgDeletePhotoFromCard(btn.getAttribute('data-id'));
            });
        });
    }

    /* Event-Listener nur auf EINE neu erstellte Karte (nach updatePhotoCard()) */
    function wireSingleCardEvents(cardEl) {
        const cb = cardEl.querySelector('.fg-photo-card__select');
        if (cb) cb.addEventListener('change', e => {
            e.stopPropagation();
            const id = cardEl.getAttribute('data-id');
            const p = uploadedPhotos.find(x => x.id === id);
            if (!p) return;
            p._selected = !!cb.checked;
            cardEl.classList.toggle('selected', p._selected);
            updateBulk();
        });
        const header = cardEl.querySelector('.js-lb-open');
        if (header) header.addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); lbOpenById(header.getAttribute('data-id')); });
        const bibInput = cardEl.querySelector('.js-bib');
        if (bibInput) bibInput.addEventListener('change', e => {
            const id = bibInput.getAttribute('data-id');
            const p = uploadedPhotos.find(x => x.id === id);
            if (p) { p.bibNumbers = parseBibs(bibInput.value); p._autoBib = false; updatePhotoCard(id); updateBulk(); }
        });
        const delBtn = cardEl.querySelector('.js-del');
        if (delBtn) delBtn.addEventListener('click', e => {
            e.preventDefault(); e.stopPropagation();
            fgDeletePhotoFromCard(delBtn.getAttribute('data-id'));
        });
    }

    function updateBulk() {
        const n = uploadedPhotos.filter(p => p._selected && p._event === currentEventId).length;
        $selCount.textContent = n;
        $bulk.classList.toggle('show', n > 0);
    }
    function updatePublishBtn() {
        $publishBtn.disabled = getCurrentPhotoList().length === 0;
    }

    /* Select-All / Select-None: SCHNELL via DOM ClassList toggeln ohne ganzen Grid neu zu bauen! */
    document.getElementById('select-all').addEventListener('click', () => {
        const list = getCurrentPhotoList();
        list.forEach(p => p._selected = true);
        $pg.querySelectorAll('.fg-photo-card').forEach(card => {
            card.classList.add('selected');
            const cb = card.querySelector('.fg-photo-card__select'); if (cb) cb.checked = true;
        });
        updateBulk();
    });
    document.getElementById('select-none').addEventListener('click', () => {
        const list = getCurrentPhotoList();
        list.forEach(p => p._selected = false);
        $pg.querySelectorAll('.fg-photo-card').forEach(card => {
            card.classList.remove('selected');
            const cb = card.querySelector('.fg-photo-card__select'); if (cb) cb.checked = false;
        });
        updateBulk();
    });

    /* Bulk Apply: Tags ändern → einzelne betroffene Karten updaten (kein ganzer Grid Rerender!) */
    document.getElementById('bulk-apply').addEventListener('click', () => {
        const bib = document.getElementById('bulk-bib').value;
        if (!bib) { alert('Bitte gib zuerst Startnummern ein!'); return; }
        const pb = parseBibs(bib);
        if (!pb.length) return;
        let n = 0;
        const updatedIds = [];
        uploadedPhotos.forEach(p => {
            if (!(p._selected && p._event === currentEventId)) return;
            p.bibNumbers = Array.from(new Set([...(p.bibNumbers||[]), ...pb]));
            updatedIds.push(p.id);
            n++;
        });
        document.getElementById('bulk-bib').value = '';
        updatedIds.forEach(updatePhotoCard);
        updateBulk();
        renderEvents();
        alert(`${n} Bilder aktualisiert!`);
    });

    /* ================================================================
     *  LIGHTBOX (große Bildansicht + Bearbeiten)
     * ================================================================ */
    const $lb = document.getElementById('admin-lightbox');
    const $lbImg = document.getElementById('lb-img');
    const $lbFilename = document.getElementById('lb-filename');
    const $lbPosition = document.getElementById('lb-position');
    const $lbBib = document.getElementById('lb-bib');
    const $lbProgressFill = document.getElementById('lb-progress-fill');
    const $lbProgressText = document.getElementById('lb-progress-text');
    const $lbSaveStatus = document.getElementById('lb-savestatus');

    /* ---- Speicher-Status (unten rechts in der Sidebar) ---- */
    let _lbStatusTimer = null;
    function lbSetStatus(kind, text) {
        if (!$lbSaveStatus) return;
        $lbSaveStatus.className = 'admin-lb__savestatus' + (kind ? ' ' + kind : '');
        $lbSaveStatus.textContent = text || '';
        if (_lbStatusTimer) { clearTimeout(_lbStatusTimer); _lbStatusTimer = null; }
        if (kind === 'ok') {
            _lbStatusTimer = setTimeout(() => { if ($lbSaveStatus) $lbSaveStatus.textContent = ''; }, 1800);
        }
    }

    /* ---- Fortschritt: welches Bild + wie viele schon getaggt ---- */
    function lbUpdateProgress() {
        const total = lbCurrentList.length;
        const tagged = lbCurrentList.filter(p => (p.bibNumbers || []).length > 0).length;
        const pct = total ? Math.round(tagged / total * 100) : 0;
        if ($lbProgressFill) $lbProgressFill.style.width = pct + '%';
        if ($lbProgressText) $lbProgressText.textContent = `${tagged} / ${total} getaggt (${pct}%)`;
        if ($lbPosition) $lbPosition.textContent = total ? `Bild ${lbCurrentIndex + 1}/${total}` : '';
    }

    /* ---- Hintergrund-Speichern: schreibt NUR die Startnummer in events.json ----
     * Requests laufen STRIKT NACHEINANDER (Queue) → keine Race-Condition beim
     * Schreiben der events.json bei sehr schnellem Tippen! */
    const _bibSaveQueue = [];
    let _bibSaveBusy = false;
    function lbQueueServerSave(p) {
        /* Nur Fotos, die SCHON am Server liegen (neue Bilder kommen erst beim Veröffentlichen rauf) */
        if (!p || !p.src || p.file) return;
        const filename = basename(p.src || p.filename);
        const job = { eventId: currentEventId, filename, bibNumbers: (p.bibNumbers || []).slice() };
        /* Gleiches Foto erneut geändert → alten Job ersetzen (nicht doppelt schreiben) */
        for (let i = _bibSaveQueue.length - 1; i >= 0; i--) {
            if (_bibSaveQueue[i].filename === filename) _bibSaveQueue.splice(i, 1);
        }
        _bibSaveQueue.push(job);
        lbSaveDrain();
    }
    async function lbSaveDrain() {
        if (_bibSaveBusy) return;
        _bibSaveBusy = true;
        while (_bibSaveQueue.length) {
            const job = _bibSaveQueue.shift();
            try {
                const res = await fetch('save_bib.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(Object.assign({ csrf: fgAdminCsrf() }, job))
                });
                const data = await res.json().catch(() => ({ ok: false }));
                if (data && data.ok) lbSetStatus('ok', 'Auf Server gespeichert');
                else lbSetStatus('warn', (data && data.message) || 'nicht gespeichert');
            } catch (e) {
                lbSetStatus('warn', 'Offline – Änderung nur lokal');
            }
        }
        _bibSaveBusy = false;
    }

    function lbOpenById(photoId) {
        lbCurrentList = getCurrentPhotoList();
        const idx = lbCurrentList.findIndex(p => p.id === photoId);
        if (idx === -1) return;
        lbCurrentIndex = idx;
        lbRender();
        $lb.classList.add('show');
        document.body.style.overflow = 'hidden';
    }
    function lbClose() {
        $lb.classList.remove('show');
        document.body.style.overflow = '';
    }
    function lbRender() {
        if (lbCurrentIndex < 0 || lbCurrentIndex >= lbCurrentList.length) return;
        const p = lbCurrentList[lbCurrentIndex];
        $lbImg.src = p.previewUrl;
        $lbImg.alt = p.filename;
        $lbFilename.textContent = p.filename;
        $lbBib.value = (p.bibNumbers || []).join(', ');
        lbUpdateProgress();
        lbSetStatus('', '');
        /* Fokus IMMER zurück ins Nummern-Feld → unterbrechungsfreies Tippen am Ziffernblock! */
        requestAnimationFrame(() => { try { $lbBib.focus(); $lbBib.select(); } catch (e) {} });
        setTimeout(() => { try { if (document.activeElement !== $lbBib) { $lbBib.focus(); $lbBib.select(); } } catch (e) {} }, 90);
    }
    function lbSaveCurrent() {
        const p = lbCurrentList[lbCurrentIndex];
        if (!p) return null;
        p.bibNumbers = parseBibs($lbBib.value);
        lbQueueServerSave(p); /* im Hintergrund auf den Server schreiben (ohne Seiten-Reload!) */
        return p;
    }
    function lbNext() {
        if (lbCurrentIndex < lbCurrentList.length - 1) {
            const saved = lbSaveCurrent();
            if (saved) updatePhotoCard(saved.id);
            lbCurrentIndex++;
            lbRender();
        }
    }
    function lbPrev() {
        if (lbCurrentIndex > 0) {
            const saved = lbSaveCurrent();
            if (saved) updatePhotoCard(saved.id);
            lbCurrentIndex--;
            lbRender();
        }
    }
    function lbSaveAndNext() {
        const saved = lbSaveCurrent();
        if (saved) updatePhotoCard(saved.id);
        if (lbCurrentIndex < lbCurrentList.length - 1) {
            lbCurrentIndex++;
            lbRender();
        } else {
            lbUpdateProgress();
            updateBulk(); renderEvents();
            alert(`Alle ${lbCurrentList.length} Bilder durchgesehen!`);
            lbClose();
        }
    }

    /* Bild löschen (Datei + alle Auflösungen) direkt aus der Lightbox */
    async function lbDeleteCurrent() {
        const p = lbCurrentList[lbCurrentIndex];
        if (!p) return;
        if (!(await fgDeletePhoto(p.id))) return;
        lbCurrentList.splice(lbCurrentIndex, 1);
        renderPhotos(); updateBulk(); updatePublishBtn(); renderEvents();
        if (lbCurrentList.length === 0) { lbClose(); return; }
        if (lbCurrentIndex >= lbCurrentList.length) lbCurrentIndex = lbCurrentList.length - 1;
        lbRender();
    }

    document.getElementById('lb-close').addEventListener('click', () => {
        const s = lbSaveCurrent(); if (s) updatePhotoCard(s.id);
        lbClose(); updateBulk(); renderEvents();
    });
    document.getElementById('lb-prev').addEventListener('click', lbPrev);
    document.getElementById('lb-next').addEventListener('click', lbNext);
    document.getElementById('lb-prev-top').addEventListener('click', () => { const s = lbSaveCurrent(); if (s) updatePhotoCard(s.id); lbPrev(); });
    document.getElementById('lb-save-top').addEventListener('click', lbSaveAndNext);
    document.getElementById('lb-save-sidebar').addEventListener('click', lbSaveAndNext);
    document.getElementById('lb-copy-bib').addEventListener('click', async () => {
        try { await navigator.clipboard.writeText($lbBib.value); } catch(e){}
    });
    document.getElementById('lb-delete').addEventListener('click', lbDeleteCurrent);
    $lb.addEventListener('click', e => {
        if (e.target !== $lb) return;
        const s = lbSaveCurrent(); if (s) updatePhotoCard(s.id);
        lbClose(); updateBulk(); renderEvents();
    });

    /* ================================================================
     *  🎯 STARTNUMMERN-MODUS: reine Tastatur-Steuerung
     *    Enter        → speichern & nächstes Bild
     *    → (Rechts)   → nächstes Bild   (speichert ebenfalls → nichts geht verloren)
     *    ← (Links)    → vorheriges Bild (falls man sich vertippt hat)
     *    ESC          → schließen
     *  Alles funktioniert AUCH während der Fokus im Nummern-Feld liegt!
     * ================================================================ */
    document.addEventListener('keydown', e => {
        if (!$lb.classList.contains('show')) return;
        const isField = (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA'));
        const k = e.key;

        /* Strg/Cmd + S → Speichern & Weiter */
        if ((e.ctrlKey || e.metaKey) && (k === 's' || k === 'S')) { e.preventDefault(); lbSaveAndNext(); return; }

        /* Enter → Speichern & Weiter (auch direkt im Nummern-Feld!) */
        if (k === 'Enter') { e.preventDefault(); lbSaveAndNext(); return; }

        /* ESC → schließen (letzte Eingabe wird gespeichert) */
        if (k === 'Escape') {
            const s = lbSaveCurrent(); if (s) updatePhotoCard(s.id);
            lbClose(); updateBulk(); renderEvents();
            return;
        }

        /* Pfeiltasten → blättern (funktioniert auch im Nummern-Feld = schneller Workflow!) */
        if (k === 'ArrowRight') { e.preventDefault(); lbNext(); return; }
        if (k === 'ArrowLeft')  { e.preventDefault(); lbPrev(); return; }

        /* Delete/Entf → aktuelles Bild löschen (nur außerhalb des Eingabefelds, damit Text-Löschen funktioniert) */
        if ((k === 'Delete' || k === 'Entf') && !isField) { e.preventDefault(); lbDeleteCurrent(); return; }

        /* Außerhalb von Feldern: S = Speichern & Weiter */
        if (!isField && (k === 's' || k === 'S')) lbSaveAndNext();
    });

    /* 🎯 Einstieg: Startnummern-Modus beim ersten noch nicht getaggten Bild starten */
    const $bibModeBtn = document.getElementById('bib-mode-btn');
    if ($bibModeBtn) $bibModeBtn.addEventListener('click', () => {
        const list = getCurrentPhotoList();
        if (!list.length) { alert('Keine Bilder geladen – bitte zuerst Bilder reinziehen oder ein Event wählen.'); return; }
        const firstUntagged = list.find(p => !(p.bibNumbers || []).length) || list[0];
        lbOpenById(firstUntagged.id);
    });

    /* ================================================================
     *  🤖 AUTOMATISCHE STARTNUMMERN-ERKENNUNG (offline OCR)
     *  Läuft nur im Browser, kostenlos. Erkannte Nummern werden ins
     *  Startnummern-Feld übernommen und mit „auto" markiert.
     * ================================================================ */
    const OCR_LS_KEY   = 'rvhard-ocr-enabled';
    const $ocrEnable   = document.getElementById('ocr-enable');
    const $ocrStatus   = document.getElementById('ocr-status');
    const $ocrStop     = document.getElementById('ocr-stop');
    const $ocrSelected = document.getElementById('ocr-selected');
    let _ocrTotal = 0, _ocrDone = 0;

    /* Einstellung merken (Standard: an) */
    try {
        if (localStorage.getItem(OCR_LS_KEY) === '0' && $ocrEnable) $ocrEnable.checked = false;
    } catch (e) {}

    if ($ocrEnable) $ocrEnable.addEventListener('change', () => {
        try { localStorage.setItem(OCR_LS_KEY, $ocrEnable.checked ? '1' : '0'); } catch (e) {}
        if ($ocrEnable.checked) {
            /* Nachträglich aktiviert → schon geladene, noch nicht getaggte Fotos einreihen */
            fgOcrEnqueue(getCurrentPhotoList().filter(p => p.file && !(p.bibNumbers || []).length));
        }
    });

    /* Fotos zur Erkennung einreihen (nur wenn Automatik aktiv) */
    function fgOcrEnqueue(photos) {
        if (!$ocrEnable || !$ocrEnable.checked) return;
        if (!window.FGBibOcr) return;
        const list = (photos || []).filter(p => p && p.file && !(p.bibNumbers || []).length);
        if (!list.length) return;
        _ocrTotal += list.length;
        window.FGBibOcr.enqueue(list);
        fgOcrUpdateStatus();
    }

    /* Statuszeile + Stopp-Button aktualisieren */
    function fgOcrUpdateStatus() {
        if (!$ocrStatus) return;
        const running = window.FGBibOcr ? window.FGBibOcr.isRunning() : false;
        const pending = window.FGBibOcr ? window.FGBibOcr.queueLength() : 0;
        if (running || pending) {
            $ocrStatus.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Erkenne Startnummern… (${_ocrDone}/${_ocrTotal})`;
            if ($ocrStop) $ocrStop.style.display = '';
        } else {
            if ($ocrStop) $ocrStop.style.display = 'none';
            if (_ocrDone > 0) $ocrStatus.innerHTML = `<i class="fa-solid fa-circle-check" style="color:var(--a-success);"></i> ${_ocrDone} Bild(er) automatisch geprüft`;
            else $ocrStatus.textContent = '';
        }
    }

    if (window.FGBibOcr) {
        window.FGBibOcr.on({
            onState: () => fgOcrUpdateStatus(),
            onResult: (photo) => {
                _ocrDone++;
                /* Betroffene Karte aktualisieren, falls gerade sichtbar */
                if (photo._event === currentEventId) { updatePhotoCard(photo.id); updateBulk(); }
            }
        });
    }

    if ($ocrStop) $ocrStop.addEventListener('click', () => { if (window.FGBibOcr) window.FGBibOcr.stop(); });

    if ($ocrSelected) $ocrSelected.addEventListener('click', () => {
        if (!window.FGBibOcr) { alert('OCR-Modul konnte nicht geladen werden.'); return; }
        const sel = getCurrentPhotoList().filter(p => p._selected && p.file && !(p.bibNumbers || []).length);
        if (!sel.length) {
            alert('Keine passenden Bilder ausgewählt.\n\nHinweis: Nur frisch gezogene Bilder (noch nicht getaggt) können offline erkannt werden.');
            return;
        }
        _ocrTotal += sel.length;
        window.FGBibOcr.enqueue(sel);
        fgOcrUpdateStatus();
    });

    /* ================================================================
     *  SERVER PING + AUTO-PUBLISH (Upload Button)
     * ================================================================ */
    function setServerStatus(cls, msg) {
        const dot = document.getElementById('server-dot');
        const txt = document.getElementById('server-msg');
        dot.className = 'dot ' + cls;
        txt.innerHTML = msg;
    }
    
    /* ============= RV HARD ADMIN AUTH HELPERS ============= */
    function fgAdminCsrf() {
        const el = document.getElementById('fg-admin-csrf');
        return (el && el.value) ? el.value : (window.__FG_CSRF__ || '');
    }
    function fgAdminAppendCsrf(fdOrUrl, isUrl=false) {
        const t = fgAdminCsrf();
        if (!t) return fdOrUrl;
        if (isUrl) {
            const sep = fdOrUrl.indexOf('?') === -1 ? '?' : '&';
            return fdOrUrl + sep + 'csrf=' + encodeURIComponent(t);
        }
        if (fdOrUrl && typeof fdOrUrl.append === 'function') {
            try { fdOrUrl.append('csrf', t); } catch(e){}
        }
        return fdOrUrl;
    }
    function fgAdminSessionExpired(respText) {
        let json = null;
        try { json = respText ? JSON.parse(respText) : null; } catch(e){}
        if (json && json.login_url) { window.location.href = json.login_url; return true; }
        return false;
    }
    /* ============= ENDE AUTH HELPERS ============= */
    
    async function pingServer() {
        try {
            /* 🔥🔥 SUBDOMAIN KOMPATIBEL! Statt /fotos/admin/upload.php → RELATIV zum aktuellen HTML!
               Also egal ob admin unter fotos.rv-hard.at/admin/upload.php ODER rv-hard.at/fotos/admin/upload.php
               → funktioniert! */
            const r = await fetch(fgAdminAppendCsrf('./upload.php?action=ping&_=' + Date.now(), true), { method: 'GET', credentials: 'same-origin' });
            if (!r.ok) {
                const txt = await r.text();
                if (r.status === 401 && fgAdminSessionExpired(txt)) return;
                throw new Error('HTTP ' + r.status);
            }
            const j = await r.json();
            if (!j.ok) throw new Error(j.msg || 'Fehler');
            if (j.data_writable) {
                setServerStatus('ok', `Server bereit`);
            } else {
                /* Pfad-Ausgabe dynamisch basierend auf Antwort! */
                const dataPath = j.data_prefix || '/fotos/data/';
                setServerStatus('warn', `Ordner <code>${fgEscapeHtml(dataPath)}</code> nicht beschreibbar – bitte CHMOD 755 setzen!`);
            }
        } catch(err) {
            setServerStatus('err', `Upload-Endpoint nicht erreichbar (PHP? Rechte?)`);
        }
    }
    setTimeout(pingServer, 300);

    $publishBtn.addEventListener('click', async () => {
        const list = getCurrentPhotoList();
        if (list.length === 0) return alert('Keine Bilder!');
        const pickItem = buildPickerItems().find(i => i.id === currentEventId);
        if (!pickItem) return alert('Unbekanntes Event – bitte oben ein Event auswählen!');
        const year = String(pickItem.id).match(/20\d{2}/)?.[0] || $yearSel.value;
        const folder = pickItem.folder;

        const ohne = list.filter(p => !p.bibNumbers || p.bibNumbers.length === 0).length;
        if (ohne > 0) {
            const jn = confirm(`${ohne} Bilder ohne Startnummern! Trotzdem veröffentlichen?`);
            if (!jn) return;
        }

        /* 🔥 Prüfung: Fehlen File-Objekte (also wurden Bilder nicht neu gezogen nach Reload?) */
        const withoutFile = list.filter(p => !p.file || typeof p.file.arrayBuffer !== 'function').length;
        if (withoutFile > 0) {
            const jn = confirm(
                `${withoutFile}/${list.length} Bilder haben KEINE Originaldaten mehr!\n\n` +
                `Das passiert wenn:\n` +
                `  → Du die Seite NEU GELADEN hast, nachdem Bilder gezogen wurden\n` +
                `  → Bilder waren nur Vorschau aus einem alten Publish.\n\n` +
                `TROTZDEM FORTFAHREN?\n` +
                `(Bilder mit Startnummern aus alten Publikationen bleiben erhalten! Neue Bilder müssen unbedingt neu gezogen werden!)`
            );
            if (!jn) return;
        }

        /* Metadaten-Eintrag für EIN Foto bauen — NIE src(previewUrl) als Datei mitschicken! */
        const photoMeta = p => {
            const bibNums = Array.isArray(p.bibNumbers)
                ? p.bibNumbers
                : parseBibs(String(p.bibNumbers || ''));
            const entry = {
                id: p.id,
                originalName: String(p.filename || p.originalName || 'img.jpg').trim(),
                bibNumbers: bibNums
            };
            /* 🔥 WICHTIG: Bestehende Fotos (aus events.json) MÜSSEN .src senden!
               Sonst erkennt upload.php nicht dass Foto schon existiert und würde es nicht mergen! */
            if (p.src) entry.src = String(p.src).trim();
            if (p.thumbnail) entry.thumbnail = String(p.thumbnail).trim();
            if (p.display)   entry.display   = String(p.display).trim();
            return entry;
        };

        /* 🔥 BATCHING: PHP nimmt standardmäßig nur max_file_uploads (20) Dateien pro
           Request an und verwirft den Rest still! Deshalb in kleinen Häppchen senden.
           Jeder Batch wird einzeln in events.json gemergt (upload.php bewahrt Alte auf). */
        const BATCH_SIZE = 12;
        const withFileList = list.filter(p => p.file && typeof p.file.arrayBuffer === 'function');
        const batches = [];
        for (let i = 0; i < withFileList.length; i += BATCH_SIZE) batches.push(withFileList.slice(i, i + BATCH_SIZE));
        if (batches.length === 0) batches.push([]); /* nur Metadaten (Merge bestehender Fotos) */
        console.log(`[Publish] ${withFileList.length} Datei(en) in ${batches.length} Batch(es), ${list.length} Einträge gesamt (${withoutFile} ohne Datei)`);

        /* 2) UI sperren + Progress */
        $publishBtn.disabled = true;
        $publishBtn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Wird hochgeladen…`;
        document.getElementById('progress-wrap').classList.add('show');
        const $pb = document.getElementById('progress-bar');
        const $pt = document.getElementById('progress-text');
        $pt.style.display = 'block';
        $pt.style.color = '';
        document.getElementById('success-msg').style.display = 'none';

        /* FormData für einen Batch (erster Batch sichert ALLE Startnummern) */
        const buildForm = (batch, firstBatch) => {
            const fd = new FormData();
            fd.append('action', 'publish');
            fgAdminAppendCsrf(fd);
            if (!fd.has('csrf')) { console.warn('CSRF Token fehlt!'); }
            const metaSource = firstBatch ? list : batch;
            fd.append('metadata', JSON.stringify({
                eventId: currentEventId, folder, year, discKey: pickItem.custom ? '' : pickItem.key,
                photos: metaSource.map(photoMeta)
            }));
            batch.forEach(p => fd.append('images[]', p.file, p.filename));
            return fd;
        };

        const sendBatch = (fd, batchIdx) => new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', './upload.php', true); /* 🔥 SUBDOMAIN KOMPATIBEL: RELATIV! */
            xhr.upload.onprogress = e => {
                if (e.lengthComputable) {
                    const per = 100 / batches.length;
                    const pct = Math.min(100, Math.round(batchIdx * per + (e.loaded / e.total) * per));
                    $pb.style.width = pct + '%';
                    $pt.textContent = `Batch ${batchIdx + 1}/${batches.length} · ${pct}% (${(e.loaded/1024/1024).toFixed(1)} von ${(e.total/1024/1024).toFixed(1)} MB)…`;
                }
            };
            xhr.onload = () => {
                try {
                    if (xhr.status === 401) { fgAdminSessionExpired(xhr.responseText); return reject(new Error('Sitzung abgelaufen – bitte neu anmelden!')); }
                    const j = JSON.parse(xhr.responseText);
                    if (!j.ok) return reject(new Error(j.msg || 'Fehler'));
                    resolve(j);
                } catch(err) { reject(new Error('Ungültige Antwort vom Server: ' + xhr.responseText.slice(0, 300))); }
            };
            xhr.onerror = () => reject(new Error('Netzwerkfehler während Upload!'));
            xhr.onabort = () => reject(new Error('Upload abgebrochen!'));
            xhr.send(fd);
        });

        try {
            let savedTotal = 0, lastJ = null;
            for (let i = 0; i < batches.length; i++) {
                const j = await sendBatch(buildForm(batches[i], i === 0), i);
                lastJ = j;
                savedTotal += (j.photos_saved_count || 0);
                $pt.textContent = `Batch ${i + 1}/${batches.length} fertig…`;
            }
            const total = (lastJ && typeof lastJ.photos_total === 'number') ? lastJ.photos_total : savedTotal;
            $pb.style.width = '100%';
            $pt.textContent = `${savedTotal} Datei(en) hochgeladen · ${total} Fotos im Event`;
            const sucMsg = document.getElementById('success-msg');
            sucMsg.style.display = 'block';
            if (lastJ && lastJ.preview_url) document.getElementById('success-link').href = lastJ.preview_url;
            $publishBtn.innerHTML = `<i class="fa-solid fa-check"></i> Nochmal veröffentlichen`;
            $publishBtn.disabled = false;
            setTimeout(pingServer, 500);
        } catch(err) {
            console.error(err);
            $pb.style.width = '0%';
            $pt.textContent = 'Fehler: ' + (err.message || String(err));
            $pt.style.color = 'var(--a-danger)';
            alert('Upload fehlgeschlagen!\n' + (err.message || String(err)));
            $publishBtn.innerHTML = `<i class="fa-solid fa-cloud-arrow-up"></i> Erneut versuchen`;
            $publishBtn.disabled = false;
            setTimeout(pingServer, 300);
        }
    });

    </script>
</body>
</html>

(function () {
  const state = { user: null, authenticated: false };

  function rootPath() {
    const parts = location.pathname.split('/').filter(Boolean);
    const known = ['lightnovels', 'webnovels', 'manga', 'assistance', 'downloader', 'api'];
    const index = parts.findIndex(part => known.includes(part));
    if (index <= 0) return '/';
    return '/' + parts.slice(0, index).join('/') + '/';
  }

  const ROOT = rootPath();
  const API = ROOT + 'api/';

  function escapeHtml(value) {
    return String(value || '').replace(/[&<>'"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[char]));
  }

  function currentReturnPath() {
    const path = location.pathname + location.search;
    return path && path.startsWith('/') && !path.startsWith('//') ? path : '/';
  }

  function loginUrl(returnTo) {
    return API + 'auth/discord/start.php?return=' + encodeURIComponent(returnTo || currentReturnPath());
  }

  function formatDate(value) {
    if (!value) return '';
    const date = new Date(String(value).replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) return '';
    return date.toLocaleDateString('fr-FR', { day: '2-digit', month: 'long', year: 'numeric' });
  }

  async function requestJson(url, options) {
    const response = await fetch(url, Object.assign({ credentials: 'include' }, options || {}));
    const text = await response.text();
    const data = text ? JSON.parse(text) : {};
    if (!response.ok) throw data;
    return data;
  }

  async function loadSession() {
    try {
      const data = await requestJson(API + 'auth/me.php');
      state.authenticated = !!data.authenticated;
      state.user = data.user || null;
    } catch (error) {
      state.authenticated = false;
      state.user = null;
    }
    renderProfile();
    renderResumeSection();
    return state;
  }

  function renderProfile() {
    const wrap = document.getElementById('profileWrap');
    if (!wrap) return;
    const icon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 12c2.76 0 5-2.24 5-5s-2.24-5-5-5-5 2.24-5 5 2.24 5 5 5Zm0 2c-3.33 0-10 1.67-10 5v3h20v-3c0-3.33-6.67-5-10-5Z"/></svg>';

    if (!state.authenticated || !state.user) {
      wrap.innerHTML = `
        <button class="profile-btn" type="button" aria-label="Ouvrir le profil" aria-expanded="false">${icon}</button>
        <div class="profile-menu" id="profileMenu">
          <a class="pm-link" href="${escapeHtml(loginUrl())}">Se connecter avec Discord</a>
          <a class="pm-link" href="https://discord.gg/AvEtEudWcq" target="_blank" rel="noopener">Serveur Discord</a>
        </div>`;
    } else {
      const avatar = state.user.avatar_url ? `<img src="${escapeHtml(state.user.avatar_url)}" alt="Avatar Discord">` : icon;
      const name = state.user.display_name || state.user.username || 'Profil';
      const memberSince = formatDate(state.user.created_at);
      wrap.innerHTML = `
        <button class="profile-btn" type="button" aria-label="Ouvrir le profil" aria-expanded="false">${avatar}</button>
        <div class="profile-menu" id="profileMenu">
          <div class="pm-head">
            ${state.user.avatar_url ? `<img class="pm-avatar" src="${escapeHtml(state.user.avatar_url)}" alt="Avatar Discord">` : ''}
            <div>
              <div class="pm-name">${escapeHtml(name)}</div>
              <div class="pm-user">@${escapeHtml(state.user.username || '')}</div>
              ${memberSince ? `<div class="pm-sync">Membre depuis ${escapeHtml(memberSince)}</div>` : '<div class="pm-sync">Progression synchronisee</div>'}
            </div>
          </div>
          <a class="pm-link" href="${ROOT}profil.html">Profil</a>
          <a class="pm-link" href="${ROOT}#resumeReadingSection">Reprendre ma lecture</a>
          <a class="pm-link" href="https://discord.gg/AvEtEudWcq" target="_blank" rel="noopener">Serveur Discord</a>
          <a class="pm-link pm-logout" href="${API}auth/discord/logout.php?return=${encodeURIComponent(currentReturnPath())}">Se deconnecter</a>
        </div>`;
    }

    const btn = wrap.querySelector('.profile-btn');
    const menu = wrap.querySelector('.profile-menu');
    btn && menu && btn.addEventListener('click', event => {
      event.preventDefault();
      const active = menu.classList.toggle('active');
      btn.setAttribute('aria-expanded', active ? 'true' : 'false');
    });
    document.addEventListener('click', event => {
      if (!wrap.contains(event.target) && menu) {
        menu.classList.remove('active');
        btn && btn.setAttribute('aria-expanded', 'false');
      }
    }, { once: false });
  }

  function progressLabel(item) {
    if (item.work_type === 'lightnovel') return item.tome ? `Light Novel - Tome ${item.tome}` : 'Light Novel';
    if (item.work_type === 'webnovel') return item.chapter ? `Web Novel - Chapitre ${item.chapter}` : 'Web Novel';
    if (item.work_type === 'manga') {
      if (item.chapter) return `Manga - Chapitre ${item.chapter}`;
      if (item.tome) return `Manga - Tome ${item.tome}`;
      return 'Manga';
    }
    return item.chapter ? `Chapitre ${item.chapter}` : item.tome ? `Tome ${item.tome}` : '';
  }

  async function renderResumeSection() {
    const section = document.getElementById('resumeReadingSection');
    const grid = document.getElementById('resumeReadingGrid');
    if (!section || !grid) return;
    if (!state.authenticated) {
      section.hidden = true;
      grid.innerHTML = '';
      return;
    }
    try {
      const data = await requestJson(API + 'progress/?limit=5');
      const items = data.items || [];
      if (!items.length) {
        section.hidden = true;
        grid.innerHTML = '';
        return;
      }
      grid.innerHTML = items.map(item => `<div class="progress-entry"><a class="resume-card" href="${escapeHtml(item.last_url)}">
          <img src="${escapeHtml(item.cover || '')}" alt="${escapeHtml(item.title)}" onerror="this.style.display='none'">
          <div class="resume-info"><h3>${escapeHtml(item.title)}</h3><span>${escapeHtml(progressLabel(item))}</span><strong>Continuer</strong></div>
        </a><button type="button" class="remove-progress" data-work-id="${escapeHtml(item.work_id)}" data-work-type="${escapeHtml(item.work_type)}" title="Supprimer cette progression" aria-label="Supprimer la progression : ${escapeHtml(item.title)} (${escapeHtml(progressLabel(item))})">&times;</button></div>`).join('');
      section.hidden = false;
    } catch (error) {
      section.hidden = true;
    }
  }

  async function saveProgress(payload) {
    if (!state.authenticated) return;
    try {
      await requestJson(API + 'progress/', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      renderResumeSection();
    } catch (error) {
      console.warn('Progression non sauvegardee', error);
    }
  }

  function pageSlug(type) {
    const parts = location.pathname.split('/').filter(Boolean);
    const index = parts.indexOf(type);
    return index >= 0 ? parts[index + 1] : '';
  }

  function absoluteUrl(relative) {
    const url = new URL(relative, location.href);
    return url.pathname + url.search;
  }

  function inferTitle() {
    const h1 = document.querySelector('h1');
    return (document.body.dataset.workTitle || (h1 && h1.textContent) || document.title || '').replace(/\s+[–-]\s+NovelNeko.*/i, '').trim();
  }

  function inferCover() {
    const cover = document.querySelector('.cover, .novel-info-container img, img[alt]');
    return cover ? absoluteUrl(cover.getAttribute('src')) : '';
  }

  function trackWebNovelChapter(chapter) {
    const slug = document.body.dataset.workId || pageSlug('webnovels');
    if (!slug || !chapter) return;
    saveProgress({
      work_id: slug,
      work_type: 'webnovel',
      title: document.body.dataset.workTitle || inferTitle().replace(/\s+-\s+Chapitre\s+\d+.*/i, ''),
      cover: document.body.dataset.workCover || absoluteUrl('cover.jpg'),
      chapter: Number(chapter),
    });
  }

  function trackMangaTome(tome) {
    const slug = document.body.dataset.workId || pageSlug('manga');
    if (!slug || !tome) return;
    saveProgress({
      work_id: slug,
      work_type: 'manga',
      title: document.body.dataset.workTitle || inferTitle().replace(/\s+-\s+Tome\s+\d+.*/i, ''),
      cover: document.body.dataset.workCover || absoluteUrl('cover.jpg'),
      tome: Number(tome),
    });
  }

  function attachWebNovelAutoTracking() {
    if (!location.pathname.includes('/webnovels/') || !location.pathname.endsWith('/lecture.html')) return;
    const chapter = Number(new URLSearchParams(location.search).get('chapitre'));
    if (chapter > 0) trackWebNovelChapter(chapter);
  }

  function attachMangaAutoTracking() {
    if (!location.pathname.includes('/manga/') || !location.pathname.endsWith('/lecture.html')) return;
    const tome = Number(new URLSearchParams(location.search).get('tome'));
    if (tome > 0) trackMangaTome(tome);
  }

  function attachLightNovelTracking() {
    if (!location.pathname.includes('/lightnovels/')) return;
    const slug = document.body.dataset.workId || pageSlug('lightnovels');
    if (!slug) return;
    document.querySelectorAll('a[href$=".pdf"]').forEach(link => {
      if (link.dataset.progressBound === '1') return;
      link.dataset.progressBound = '1';
      link.addEventListener('click', () => {
        const href = link.getAttribute('href') || '';
        const match = href.match(/tome(\d+)\.pdf/i) || link.textContent.match(/tome\s*(\d+)/i);
        saveProgress({
          work_id: slug,
          work_type: 'lightnovel',
          title: document.body.dataset.workTitle || inferTitle(),
          cover: document.body.dataset.workCover || inferCover(),
          tome: match ? Number(match[1]) : null,
        });
      });
    });
  }

  function migrateLocalProgress() {
    if (!state.authenticated) return;
    try {
      const raw = localStorage.getItem('novelnekoReadingProgress');
      if (!raw || localStorage.getItem('novelnekoReadingProgressMigrated') === 'true') return;
      const items = JSON.parse(raw);
      if (!Array.isArray(items)) return;
      items.forEach(item => saveProgress(item));
      localStorage.setItem('novelnekoReadingProgressMigrated', 'true');
    } catch (error) { }
  }

  document.addEventListener('click', async event => {
    const button = event.target.closest('.remove-progress');
    if (!button || button.disabled) return;
    event.preventDefault();
    button.disabled = true;
    try {
      await requestJson(API + 'progress/', {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          work_id: button.dataset.workId,
          work_type: button.dataset.workType,
        }),
      });
      location.reload();
    } catch (error) {
      button.disabled = false;
      alert('Impossible de supprimer la progression. Reessaie.');
    }
  });

  document.addEventListener('DOMContentLoaded', async () => {
    await loadSession();
    migrateLocalProgress();
    attachWebNovelAutoTracking();
    attachLightNovelTracking();
    attachMangaAutoTracking();
  });

  window.NovelNekoAuth = {
    get state() { return state; },
    saveProgress,
    trackWebNovelChapter,
    trackMangaTome,
    refreshProgress: renderResumeSection,
    loginUrl,
  };
})();

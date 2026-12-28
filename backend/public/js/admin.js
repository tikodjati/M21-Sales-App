document.addEventListener('DOMContentLoaded', () => {
  // Top navigation progress bar for instant click/submit feedback
  const progressBar = document.createElement('div');
  progressBar.className = 'nav-progress-bar';
  progressBar.setAttribute('aria-hidden', 'true');
  document.body.appendChild(progressBar);

  function startProgress() {
    progressBar.classList.remove('is-finishing');
    void progressBar.offsetWidth;
    progressBar.classList.add('is-loading');
  }

  function resetProgress() {
    progressBar.classList.remove('is-loading', 'is-finishing');
  }

  document.addEventListener('click', (e) => {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const link = e.target.closest('a[href]');
    if (!link) return;
    if (link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
    const rawHref = link.getAttribute('href') || '';
    if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('javascript:') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:')) return;
    try {
      const targetUrl = new URL(link.href, window.location.origin);
      if (targetUrl.origin !== window.location.origin) return;
      if (targetUrl.href === window.location.href) return;
      startProgress();
    } catch (_) {}
  });

  document.addEventListener('submit', (e) => {
    if (!e.defaultPrevented) startProgress();
  });

  window.addEventListener('pageshow', resetProgress);

  // Light / Dark theme toggle (persisted in localStorage)
  function syncThemeButtons() {
    const isDark = document.documentElement.classList.contains('dark');
    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
      btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
      btn.setAttribute('aria-label', isDark ? 'Ganti ke tema terang' : 'Ganti ke tema gelap');
      const labelEl = btn.querySelector('[data-theme-label]');
      if (labelEl) labelEl.textContent = isDark ? 'Terang' : 'Gelap';
    });
  }

  syncThemeButtons();
  document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const nextDark = !document.documentElement.classList.contains('dark');
      document.documentElement.classList.toggle('dark', nextDark);
      try {
        localStorage.setItem('m21_theme', nextDark ? 'dark' : 'light');
      } catch (_) {}
      syncThemeButtons();
    });
  });

  // Native <dialog> mobile drawer
  const drawer = document.getElementById('mobileDrawer');
  const openMenuBtn = document.getElementById('mobileMenuBtn');
  const closeMenuBtn = document.getElementById('closeDrawerBtn');

  if (drawer && openMenuBtn) {
    openMenuBtn.addEventListener('click', () => {
      drawer.showModal();
      openMenuBtn.setAttribute('aria-expanded', 'true');
    });
    drawer.addEventListener('close', () => {
      openMenuBtn.setAttribute('aria-expanded', 'false');
    });
    drawer.addEventListener('click', (e) => {
      if (e.target === drawer) drawer.close();
    });
  }
  if (drawer && closeMenuBtn) {
    closeMenuBtn.addEventListener('click', () => drawer.close());
  }

  // Native <dialog> Command Palette (Ctrl+K / Cmd+K)
  const palette = document.getElementById('commandPalette');
  const openCmdBtn = document.getElementById('openCmdBtn');
  const cmdInput = document.getElementById('cmdSearchInput');
  const cmdItems = palette ? Array.from(palette.querySelectorAll('.cmd-item')) : [];

  function openPalette() {
    if (!palette) return;
    if (!palette.open) palette.showModal();
    if (cmdInput) {
      cmdInput.value = '';
      filterCommands('');
      cmdInput.focus();
    }
  }

  function filterCommands(q) {
    const term = q.trim().toLowerCase();
    cmdItems.forEach((item) => {
      const text = (item.dataset.keywords || item.textContent || '').toLowerCase();
      item.hidden = term !== '' && !text.includes(term);
    });
  }

  if (openCmdBtn) {
    openCmdBtn.addEventListener('click', openPalette);
  }
  if (palette) {
    palette.addEventListener('click', (e) => {
      if (e.target === palette) palette.close();
    });
  }
  if (cmdInput) {
    cmdInput.addEventListener('input', () => filterCommands(cmdInput.value));
  }

  document.addEventListener('keydown', (e) => {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      if (palette && palette.open) {
        palette.close();
      } else {
        openPalette();
      }
    }
  });

  // Real-time Indonesian thousands separator for Rupiah inputs
  function formatThousands(raw) {
    const digits = String(raw || '').replace(/[^0-9]/g, '').replace(/^0+(?=\d)/, '');
    if (!digits) return '';
    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  document.querySelectorAll('input[data-rupiah]').forEach((input) => {
    if (input.value) {
      input.value = formatThousands(input.value);
    }
    input.addEventListener('input', () => {
      const prevLen = input.value.length;
      const cursor = input.selectionStart || prevLen;
      const formatted = formatThousands(input.value);
      input.value = formatted;
      const delta = formatted.length - prevLen;
      const nextPos = Math.max(0, Math.min(formatted.length, cursor + delta));
      try {
        input.setSelectionRange(nextPos, nextPos);
      } catch (_) {}
    });
  });

  // Auto-submit dropdown filters on Master Produk & Retur
  document.querySelectorAll('select[data-auto-submit]').forEach((sel) => {
    sel.addEventListener('change', () => {
      if (sel.form) {
        startProgress();
        sel.form.submit();
      }
    });
  });

  // Live Product Search Autocomplete (exact + typo-tolerant suggestions)
  const suggestInput = document.querySelector('[data-product-suggest]');
  const suggestPanel = document.getElementById('product-suggest-list');
  const productSearchForm = document.getElementById('productSearchForm');

  if (suggestInput && suggestPanel && productSearchForm) {
    const suggestUrl = suggestInput.dataset.suggestUrl || '';
    const suggestStatus = suggestInput.dataset.suggestStatus || 'all';
    const suggestPrinciple = suggestInput.dataset.suggestPrinciple || '';
    const suggestCategory = suggestInput.dataset.suggestCategory || '';
    const suggestUnit = suggestInput.dataset.suggestUnit || 'all';
    let debounceTimer = null;
    let abortCtrl = null;
    let currentItems = [];
    let activeIndex = -1;
    const suggestCache = new Map();

    function showSearchingStatus(query) {
      suggestPanel.textContent = '';
      const info = document.createElement('div');
      info.className = 'suggest-empty';
      info.textContent = 'Mencari rekomendasi untuk "' + query + '"...';
      suggestPanel.appendChild(info);
      suggestPanel.hidden = false;
      suggestInput.setAttribute('aria-expanded', 'true');
    }

    function formatRp(amount) {
      const n = Math.round(Number(amount) || 0);
      if (n <= 0) return '-';
      return 'Rp ' + n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function appendHighlightedText(container, text, query) {
      const str = String(text || '');
      const q = String(query || '').trim();
      if (!q) {
        container.textContent = str;
        return;
      }
      const lower = str.toLowerCase();
      const qLower = q.toLowerCase();
      const idx = lower.indexOf(qLower);
      if (idx === -1) {
        container.textContent = str;
        return;
      }
      if (idx > 0) {
        container.appendChild(document.createTextNode(str.slice(0, idx)));
      }
      const mark = document.createElement('mark');
      mark.className = 'suggest-mark';
      mark.textContent = str.slice(idx, idx + q.length);
      container.appendChild(mark);
      if (idx + q.length < str.length) {
        container.appendChild(document.createTextNode(str.slice(idx + q.length)));
      }
    }

    function closePanel() {
      suggestPanel.hidden = true;
      suggestInput.setAttribute('aria-expanded', 'false');
      suggestInput.removeAttribute('aria-activedescendant');
      activeIndex = -1;
    }

    function setActive(index) {
      const buttons = suggestPanel.querySelectorAll('.suggest-item');
      buttons.forEach((btn, i) => {
        const isActive = i === index;
        btn.classList.toggle('is-active', isActive);
        btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
        if (isActive) {
          suggestInput.setAttribute('aria-activedescendant', btn.id);
          btn.scrollIntoView({ block: 'nearest' });
        }
      });
      activeIndex = index;
    }

    function selectSuggestion(item) {
      suggestInput.value = item.product_name;
      closePanel();
      productSearchForm.submit();
    }

    function renderSuggestions(query, items) {
      suggestPanel.textContent = '';
      currentItems = items;
      activeIndex = -1;

      if (!items.length) {
        const empty = document.createElement('div');
        empty.className = 'suggest-empty';
        empty.textContent = 'Tidak ada rekomendasi produk untuk "' + query + '".';
        suggestPanel.appendChild(empty);
        suggestPanel.hidden = false;
        suggestInput.setAttribute('aria-expanded', 'true');
        return;
      }

      const exactItems = items.filter((it) => it.match_type !== 'fuzzy');
      const fuzzyItems = items.filter((it) => it.match_type === 'fuzzy');
      const ordered = exactItems.concat(fuzzyItems);
      currentItems = ordered;

      let optionIdx = 0;

      function appendGroup(label, groupItems) {
        if (!groupItems.length) return;
        const header = document.createElement('div');
        header.className = 'suggest-group-label';
        header.textContent = label;
        suggestPanel.appendChild(header);

        groupItems.forEach((item) => {
          const idx = optionIdx++;
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.id = 'product-suggest-opt-' + idx;
          btn.className = 'suggest-item';
          btn.setAttribute('role', 'option');
          btn.setAttribute('aria-selected', 'false');

          const main = document.createElement('div');
          main.className = 'suggest-main';

          const nameEl = document.createElement('div');
          nameEl.className = 'suggest-name';
          appendHighlightedText(nameEl, item.product_name, query);
          main.appendChild(nameEl);

          const meta = document.createElement('div');
          meta.className = 'suggest-meta';
          if (item.kode) {
            const codeEl = document.createElement('span');
            codeEl.className = 'suggest-code';
            codeEl.textContent = item.kode;
            meta.appendChild(codeEl);
          }
          if (item.match_type === 'fuzzy') {
            const fuzzyBadge = document.createElement('span');
            fuzzyBadge.className = 'badge badge-primary';
            fuzzyBadge.textContent = 'Mirip';
            meta.appendChild(fuzzyBadge);
          }
          if (!item.is_active) {
            const offBadge = document.createElement('span');
            offBadge.className = 'badge';
            offBadge.textContent = 'Nonaktif';
            meta.appendChild(offBadge);
          }
          if (meta.childNodes.length) {
            main.appendChild(meta);
          }

          const priceEl = document.createElement('div');
          priceEl.className = 'suggest-price';
          priceEl.textContent = formatRp(item.price_box) + '/Box';
          if (item.price_pack > 0) {
            const sub = document.createElement('span');
            sub.className = 'suggest-price-sub';
            sub.textContent = formatRp(item.price_pack) + '/Pack';
            priceEl.appendChild(sub);
          }

          btn.appendChild(main);
          btn.appendChild(priceEl);

          btn.addEventListener('mouseenter', () => setActive(idx));
          btn.addEventListener('mousedown', (e) => {
            e.preventDefault();
            selectSuggestion(item);
          });

          suggestPanel.appendChild(btn);
        });
      }

      appendGroup('Rekomendasi Produk', exactItems);
      appendGroup('Mungkin Maksud Anda', fuzzyItems);

      const footer = document.createElement('div');
      footer.className = 'suggest-footer';
      const hintLeft = document.createElement('span');
      hintLeft.textContent = 'Gunakan panah atas/bawah & Enter untuk memilih';
      const hintRight = document.createElement('span');
      hintRight.textContent = ordered.length + ' saran';
      footer.appendChild(hintLeft);
      footer.appendChild(hintRight);
      suggestPanel.appendChild(footer);

      suggestPanel.hidden = false;
      suggestInput.setAttribute('aria-expanded', 'true');
    }

    async function fetchSuggestions(rawQuery) {
      const q = rawQuery.trim();
      if (!q) {
        closePanel();
        return;
      }
      const cacheKey = [suggestStatus, suggestPrinciple, suggestCategory, suggestUnit, q.toLowerCase()].join('|');
      if (suggestCache.has(cacheKey)) {
        renderSuggestions(q, suggestCache.get(cacheKey));
        return;
      }

      showSearchingStatus(q);
      if (abortCtrl) abortCtrl.abort();
      abortCtrl = new AbortController();

      try {
        const url = new URL(suggestUrl, window.location.origin);
        url.searchParams.set('q', q);
        if (suggestStatus && suggestStatus !== 'all') {
          url.searchParams.set('status', suggestStatus);
        }
        if (suggestPrinciple) {
          url.searchParams.set('principle', suggestPrinciple);
        }
        if (suggestCategory) {
          url.searchParams.set('category', suggestCategory);
        }
        if (suggestUnit && suggestUnit !== 'all') {
          url.searchParams.set('unit', suggestUnit);
        }
        const res = await fetch(url.toString(), {
          headers: { Accept: 'application/json' },
          signal: abortCtrl.signal,
        });
        if (!res.ok) return;
        const data = await res.json();
        const items = Array.isArray(data.suggestions) ? data.suggestions : [];
        if (suggestCache.size > 60) {
          const oldestKey = suggestCache.keys().next().value;
          suggestCache.delete(oldestKey);
        }
        suggestCache.set(cacheKey, items);
        if (suggestInput.value.trim().toLowerCase() === q.toLowerCase()) {
          renderSuggestions(q, items);
        }
      } catch (err) {
        if (err && err.name === 'AbortError') return;
      }
    }

    suggestInput.addEventListener('input', () => {
      clearTimeout(debounceTimer);
      const q = suggestInput.value.trim();
      if (!q) {
        closePanel();
        return;
      }
      debounceTimer = setTimeout(() => fetchSuggestions(q), 150);
    });

    suggestInput.addEventListener('focus', () => {
      const q = suggestInput.value.trim();
      if (q && suggestPanel.hidden) {
        fetchSuggestions(q);
      }
    });

    suggestInput.addEventListener('keydown', (e) => {
      if (suggestPanel.hidden || !currentItems.length) return;
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        setActive((activeIndex + 1) % currentItems.length);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        setActive(activeIndex <= 0 ? currentItems.length - 1 : activeIndex - 1);
      } else if (e.key === 'Enter' && activeIndex >= 0 && currentItems[activeIndex]) {
        e.preventDefault();
        selectSuggestion(currentItems[activeIndex]);
      } else if (e.key === 'Escape') {
        closePanel();
      }
    });

    document.addEventListener('click', (e) => {
      if (!suggestInput.contains(e.target) && !suggestPanel.contains(e.target)) {
        closePanel();
      }
    });
  }
});

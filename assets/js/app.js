(() => {
  const boot = window.__MIMI_BOOT__ || {};
  const PORTAL = boot.portal || 'customer'; // 'customer' | 'pelanggan_only' | 'staff' | 'dapur' | 'admin'
  const TABLE_NO = new URLSearchParams(window.location.search).get('meja') || '';
  const KS = ['Menunggu', 'Diproses', 'Siap', 'Selesai'];
  const MENU_EMOJIS = ['🍲', '🍜', '🍗', '🧋', '🌶️', '🍛', '🥟', '🍤', '🍚', '🥤', '🧁', '🔥'];
  const ADDON_EMOJIS = ['🥚', '🌭', '🍡', '🧀', '🍘', '🥬', '🍄', '🥩', '🍋', '✨'];

  function initialRole() {
    if (PORTAL === 'pelanggan_only') return 'cust';
    if (PORTAL === 'dapur') return boot.user ? 'dapur' : 'login';
    if (PORTAL === 'admin') return boot.user && boot.user.role === 'admin' ? 'admin' : 'login';
    if (PORTAL === 'staff') return boot.user ? (boot.user.role === 'dapur' ? 'dapur' : 'admin') : 'login';
    return 'cust';
  }

  const S = {
    portal: PORTAL,
    role: initialRole(),
    user: boot.user || null,
    settings: boot.settings || {
      store_name: 'Seblak Teh Dewi',
      store_tagline: 'Pesan mandiri, jam pasti, dapur tertata 🌸',
      store_address: 'Jalan Raya Cibeuti',
      open_time: '10:00',
      close_time: '21:00',
      max_orders_per_slot: 3,
      qris_image_path: '',
      qris_note: '',
    },
    tab: 'menu',
    kitchenTab: 'active',
    atab: 'bayar',
    payFilter: 'pending',
    paySearch: '',
    menuSearch: '',
    menuCat: 'Semua',
    orderSearch: '',
    period: 'harian',
    customStart: new Date().toISOString().slice(0, 10),
    customEnd: new Date().toISOString().slice(0, 10),
    menus: [],
    addons: [],
    staffUsers: [],
    customerOrders: [],
    kitchenOrders: [],
    adminOrders: [],
    report: null,
    slots: {},
    cart: [],
    wizard: null,
    loginModal: null, // 'dapur' | 'admin' | null
    crudModal: null,
    resetPwModal: null,
    removeQris: false,
    err: '',
    toast: '',
    theme: localStorage.getItem('mimi_theme') || '',
    knownReadyIds: new Set(),
    knownKitchenIds: new Set(),
    bootedPoll: false,
  };

  if (S.theme) {
    document.documentElement.setAttribute('data-theme', S.theme);
  }

  const $ = (sel) => document.querySelector(sel);
  const rp = (n) => 'Rp' + Number(n || 0).toLocaleString('id-ID');
  const esc = (v) =>
    String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function currentNowHHMM() {
    const tz = S.settings.timezone && S.settings.timezone !== 'auto' ? S.settings.timezone : undefined;
    try {
      const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: tz,
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
      }).formatToParts(new Date());
      const hh = parts.find((p) => p.type === 'hour')?.value || '00';
      const mm = parts.find((p) => p.type === 'minute')?.value || '00';
      return (hh === '24' ? '00' : hh) + ':' + mm;
    } catch {
      const now = new Date();
      return String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
    }
  }

  function isWithinHours(t, open, close) {
    if (open <= close) return t >= open && t <= close;
    return t >= open || t <= close;
  }

  function isPickupPast(t, open, close, nowStr) {
    if (open <= close) return t < nowStr;
    if (nowStr >= open) return t >= open && t < nowStr;
    if (nowStr <= close) return t >= open || t < nowStr;
    return t <= close;
  }

  function isStoreOpenNow() {
    const cur = currentNowHHMM();
    const open = S.settings.open_time || '10:00';
    const close = S.settings.close_time || '21:00';
    return isWithinHours(cur, open, close);
  }

  function getSavedCodes() {
    try {
      const arr = JSON.parse(localStorage.getItem('mimi_order_codes') || '[]');
      return Array.isArray(arr) ? arr : [];
    } catch {
      return [];
    }
  }

  function rememberCode(code) {
    if (!code) return;
    const list = getSavedCodes().filter((c) => c !== code);
    list.unshift(code);
    localStorage.setItem('mimi_order_codes', JSON.stringify(list.slice(0, 20)));
  }

  let toastTimer = null;
  function showToast(msg) {
    S.toast = msg;
    renderToastOnly();
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      S.toast = '';
      renderToastOnly();
    }, 2400);
  }

  function renderToastOnly() {
    const existing = document.getElementById('mimi-toast');
    if (existing) existing.remove();
    if (S.toast) {
      const el = document.createElement('div');
      el.id = 'mimi-toast';
      el.className = 'toast';
      el.textContent = S.toast;
      document.body.appendChild(el);
    }
  }

  function playChime() {
    try {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return;
      const ctx = new Ctx();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = 'sine';
      osc.frequency.setValueAtTime(660, ctx.currentTime);
      osc.frequency.exponentialRampToValueAtTime(880, ctx.currentTime + 0.14);
      gain.gain.setValueAtTime(0.08, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.35);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      osc.stop(ctx.currentTime + 0.36);
    } catch {
      // Abaikan jika browser memblokir autoplay audio
    }
  }

  function toggleTheme() {
    const cur = document.documentElement.getAttribute('data-theme');
    const next = cur === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    localStorage.setItem('mimi_theme', next);
    S.theme = next;
    render();
  }

  function itemThumb(item, idx = 0, small = false) {
    const sizeStyle = small ? 'style="width:46px;height:46px;font-size:24px"' : '';
    if (item.image_path) {
      return `<div class="em c${idx % 6}" ${sizeStyle}><img src="${esc(item.image_path)}" alt="${esc(item.name)}"></div>`;
    }
    return `<div class="em c${idx % 6}" ${sizeStyle}>${esc(item.emoji || '🍲')}</div>`;
  }

  function chipPayStatus(ps) {
    const cls = ps === 'Lunas' ? 'ok' : ps === 'Ditolak' ? 'no' : 'wa';
    return `<span class="chip ${cls}">${esc(ps)}</span>`;
  }

  function formatOrderItemsSummary(order) {
    return (order.items || [])
      .map((it) => {
        const ads = (it.addons || [])
          .map((a) => `${esc(a.addon_name)}${a.quantity > 1 ? ' x' + a.quantity : ''}`)
          .join(', ');
        return `<div><b>${it.quantity}x ${esc(it.menu_name)}</b>${ads ? `<br><small style="color:var(--soft)">+ ${ads}</small>` : ''}</div>`;
      })
      .join('');
  }

  // =========================================================================
  // DATA LOADING & POLLING
  // =========================================================================
  async function loadMenus() {
    const res = await Api.get('api/menus.php');
    S.menus = res.menus || [];
    S.addons = res.addons || [];
  }

  async function loadSlots() {
    const res = await Api.get('api/orders.php?scope=slots');
    S.slots = res.slots || {};
    if (res.settings) S.settings = res.settings;
  }

  async function loadCustomerOrders(silent = false) {
    const codes = getSavedCodes().join(',');
    let url = 'api/orders.php?scope=customer';
    if (S.orderSearch.trim()) {
      url += '&search=' + encodeURIComponent(S.orderSearch.trim());
    } else if (codes) {
      url += '&codes=' + encodeURIComponent(codes);
    }
    const res = await Api.get(url);
    const list = res.orders || [];

    let newlyReady = false;
    for (const o of list) {
      if (o.kitchen_status === 2 && !o.customer_seen && !S.knownReadyIds.has(o.id)) {
        S.knownReadyIds.add(o.id);
        if (S.bootedPoll) newlyReady = true;
      }
    }
    if (newlyReady) {
      playChime();
      showToast('Pesananmu sudah siap diambil! 🔔');
    }

    S.customerOrders = list;
    if (!silent) render();
  }

  async function loadKitchenOrders(silent = false) {
    if (!S.user || !['dapur', 'admin'].includes(S.user.role)) return;
    const inc = S.kitchenTab === 'done' ? '&include_done=1' : '';
    const res = await Api.get('api/orders.php?scope=kitchen' + inc);
    const list = res.orders || [];

    let newIncoming = false;
    for (const o of list) {
      if (o.kitchen_status === 0 && !S.knownKitchenIds.has(o.id)) {
        S.knownKitchenIds.add(o.id);
        if (S.bootedPoll) newIncoming = true;
      }
    }
    if (newIncoming) {
      playChime();
      showToast('Ada pesanan baru masuk ke dapur! 👩‍🍳');
    }

    S.kitchenOrders = list;
    if (!silent) render();
  }

  async function loadAdminOrders(silent = false) {
    if (!S.user || S.user.role !== 'admin') return;
    let url = `api/orders.php?scope=admin&filter=${encodeURIComponent(S.payFilter)}`;
    if (S.paySearch.trim()) {
      url += '&search=' + encodeURIComponent(S.paySearch.trim());
    }
    const res = await Api.get(url);
    S.adminOrders = res.orders || [];
    if (!silent) render();
  }

  async function loadReports(silent = false) {
    if (!S.user || S.user.role !== 'admin') return;
    let url = `api/reports.php?period=${encodeURIComponent(S.period)}`;
    if (S.period === 'custom') {
      url += `&start_date=${encodeURIComponent(S.customStart)}&end_date=${encodeURIComponent(S.customEnd)}`;
    }
    const res = await Api.get(url);
    S.report = res;
    if (!silent) render();
  }

  async function loadStaffUsers(silent = false) {
    if (!S.user || S.user.role !== 'admin') return;
    const res = await Api.get('api/users.php');
    S.staffUsers = res.users || [];
    if (!silent) render();
  }

  function getPollSnapshot() {
    return JSON.stringify({
      role: S.role,
      open: isStoreOpenNow(),
      menus: S.role === 'cust' || (S.role === 'admin' && S.atab === 'menu') ? S.menus : null,
      addons: S.role === 'cust' || (S.role === 'admin' && S.atab === 'menu') ? S.addons : null,
      cust: S.role === 'cust' ? S.customerOrders : null,
      kitchen: S.role === 'dapur' ? S.kitchenOrders : null,
      admin: S.role === 'admin' && S.atab === 'bayar' ? S.adminOrders : null,
      report: S.role === 'admin' && S.atab === 'lap' ? S.report : null,
    });
  }

  async function refreshActiveRole(silent = false) {
    if (silent && S.role === 'admin' && (S.atab === 'set' || S.atab === 'staff')) {
      return;
    }
    const beforeSnap = silent ? getPollSnapshot() : '';
    try {
      if (S.role === 'cust') {
        await Promise.all([loadMenus(), loadCustomerOrders(true)]);
      } else if (S.role === 'dapur') {
        await loadKitchenOrders(true);
      } else if (S.role === 'admin') {
        if (S.atab === 'bayar') await loadAdminOrders(true);
        else if (S.atab === 'menu') await loadMenus();
        else if (S.atab === 'lap') await loadReports(true);
        else if (S.atab === 'staff') await loadStaffUsers(true);
      }
      if (!silent) {
        render();
      } else if (!S.wizard && !S.loginModal && !S.crudModal && !S.resetPwModal && !isTypingInInput()) {
        if (getPollSnapshot() !== beforeSnap) {
          render();
        }
      }
    } catch (e) {
      if (e.status === 401) {
        S.user = null;
        S.role = PORTAL === 'customer' ? 'cust' : 'login';
        render();
      }
    }
  }

  function isTypingInInput() {
    const el = document.activeElement;
    return el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.tagName === 'SELECT');
  }

  // =========================================================================
  // STAFF AUTH ACTIONS
  // =========================================================================
  async function switchRole(targetRole) {
    S.err = '';
    if (targetRole === 'cust') {
      S.role = 'cust';
      S.loginModal = null;
      await refreshActiveRole();
      return;
    }

    const allowed = S.user && (S.user.role === targetRole || S.user.role === 'admin');
    if (allowed) {
      S.role = targetRole;
      S.loginModal = null;
      await refreshActiveRole();
      return;
    }

    S.loginModal = targetRole;
    render();
  }

  async function doLogin(e) {
    if (e) e.preventDefault();
    const u = ($('#login-u')?.value || '').trim();
    const p = $('#login-p')?.value || '';
    if (!u || !p) {
      S.err = 'Username dan password wajib diisi.';
      render();
      return;
    }
    try {
      const res = await Api.post('api/auth.php', { action: 'login', username: u, password: p });
      S.user = res.user;
      if (S.loginModal) {
        S.role = res.user.role === 'admin' && S.loginModal === 'dapur' ? 'dapur' : res.user.role;
      } else if (PORTAL === 'dapur') {
        S.role = 'dapur';
      } else if (PORTAL === 'admin' && res.user.role === 'admin') {
        S.role = 'admin';
      } else {
        S.role = res.user.role === 'dapur' ? 'dapur' : 'admin';
      }
      S.loginModal = null;
      S.err = '';
      showToast(`Selamat datang, ${res.user.display_name}!`);
      await refreshActiveRole();
    } catch (err) {
      S.err = err.message;
      render();
    }
  }

  async function logout() {
    try {
      await Api.post('api/auth.php', { action: 'logout' });
    } finally {
      S.user = null;
      S.role = PORTAL === 'customer' ? 'cust' : 'login';
      showToast('Berhasil keluar.');
      render();
    }
  }

  // =========================================================================
  // CUSTOMER ORDER WIZARD & CART
  // =========================================================================
  async function startOrder(menuId) {
    const menu = S.menus.find((m) => m.id === menuId && m.is_active === 1);
    if (!menu) return;
    S.err = '';
    await loadSlots();
    S.wizard = {
      step: 1,
      menu,
      qty: 1,
      addons: {},
      svc: TABLE_NO ? 'Dine-in' : null,
      time: '',
      customer_name: localStorage.getItem('mimi_cust_name') || '',
      customer_phone: localStorage.getItem('mimi_cust_phone') || '',
      customer_note: TABLE_NO ? `Meja ${TABLE_NO}` : '',
      order: null,
    };
    render();
  }

  function closeWizard() {
    S.wizard = null;
    S.err = '';
    render();
  }

  function toMinutes(hhmm) {
    const [h, m] = hhmm.split(':').map(Number);
    return h * 60 + m;
  }

  function fromMinutes(totalMin) {
    const m = ((totalMin % 1440) + 1440) % 1440;
    return String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
  }

  function buildSuggestedTimes() {
    const open = S.settings.open_time || '10:00';
    const close = S.settings.close_time || '21:00';
    const nowStr = currentNowHHMM();
    const startMin = toMinutes(open);
    let endMin = toMinutes(close);
    if (endMin < startMin) endMin += 1440;

    const span = endMin - startMin;
    const step = span <= 240 ? 30 : 60;
    const firstTick = Math.ceil(startMin / step) * step;
    const times = [];

    for (let m = firstTick; m <= endMin; m += step) {
      const t = fromMinutes(m);
      if (isWithinHours(t, open, close) && !isPickupPast(t, open, close, nowStr)) {
        times.push(t);
      }
    }
    return times.slice(0, 8);
  }

  function wizardNext() {
    const w = S.wizard;
    if (!w) return;
    S.err = '';

    if (w.step === 1 && !w.svc) {
      S.err = 'Silakan pilih layanan terlebih dahulu.';
      render();
      return;
    }

    if (w.step === 2) {
      const inp = $('#tm');
      if (inp) w.time = inp.value;
      const t = w.time;
      const open = S.settings.open_time || '10:00';
      const close = S.settings.close_time || '21:00';
      const maxSlot = Number(S.settings.max_orders_per_slot || 3);
      const nowStr = currentNowHHMM();

      if (!t) {
        S.err = 'Jam wajib diisi.';
      } else if (!isWithinHours(t, open, close)) {
        S.err = `Di luar jam operasional (${open} - ${close}).`;
      } else if (isPickupPast(t, open, close, nowStr)) {
        S.err = `Jam ${t} sudah terlewat (sekarang ${nowStr}), pilih jam lain ya.`;
      } else if ((S.slots[t] || 0) >= maxSlot) {
        S.err = `Slot jam ${t} sudah penuh (${maxSlot}/${maxSlot}), pilih jam lain ya.`;
      }

      if (S.err) {
        render();
        return;
      }
    }

    if (w.step === 3) {
      pushWizardMenuToCart();
    }

    if (w.step === 2 && !w.menu) {
      w.step = 4;
    } else {
      w.step++;
    }
    render();
  }

  function wizardAddonQty(addonId, delta) {
    const w = S.wizard;
    if (!w) return;
    w.addons[addonId] = Math.max(0, (w.addons[addonId] || 0) + delta);
    render();
  }

  function pushWizardMenuToCart() {
    const w = S.wizard;
    if (!w || !w.menu) return;
    const selectedAddons = S.addons
      .filter((a) => (w.addons[a.id] || 0) > 0)
      .map((a) => ({
        addon_id: a.id,
        name: a.name,
        emoji: a.emoji,
        unit_price: a.price,
        quantity: w.addons[a.id],
      }));

    S.cart.push({
      menu_id: w.menu.id,
      name: w.menu.name,
      emoji: w.menu.emoji,
      unit_price: w.menu.price,
      quantity: w.qty,
      addons: selectedAddons,
    });
    w.menu = null;
    w.addons = {};
    w.qty = 1;
  }

  function openCartCheckout() {
    if (!S.cart.length) return;
    S.err = '';
    loadSlots().then(() => {
      S.wizard = {
        step: 1,
        menu: null,
        qty: 1,
        addons: {},
        svc: TABLE_NO ? 'Dine-in' : null,
        time: '',
        customer_name: localStorage.getItem('mimi_cust_name') || '',
        customer_phone: localStorage.getItem('mimi_cust_phone') || '',
        customer_note: TABLE_NO ? `Meja ${TABLE_NO}` : '',
        order: null,
      };
      render();
    });
  }

  function cartItemTotal(ci) {
    const adSum = (ci.addons || []).reduce((s, a) => s + a.unit_price * a.quantity, 0);
    return ci.unit_price * ci.quantity + adSum;
  }

  function cartGrandTotal() {
    return S.cart.reduce((s, ci) => s + cartItemTotal(ci), 0);
  }

  function updateCartQty(idx, delta) {
    if (!S.cart[idx]) return;
    S.cart[idx].quantity += delta;
    if (S.cart[idx].quantity <= 0) {
      S.cart.splice(idx, 1);
    }
    if (!S.cart.length && S.wizard && S.wizard.step === 4) {
      S.wizard = null;
      showToast('Keranjang dikosongkan.');
    }
    render();
  }

  function addMoreFromWizard() {
    S.wizard = null;
    S.tab = 'menu';
    showToast('Menu disimpan di keranjang! Silakan pilih menu lain 🍲');
    render();
  }

  async function confirmOrder() {
    const w = S.wizard;
    if (!w || !S.cart.length) return;
    const nameEl = $('#cust-name');
    const phoneEl = $('#cust-phone');
    const noteEl = $('#cust-note');
    if (nameEl) w.customer_name = nameEl.value.trim();
    if (phoneEl) w.customer_phone = phoneEl.value.trim();
    if (noteEl) w.customer_note = noteEl.value.trim();

    if (!w.customer_name) {
      S.err = 'Nama pemesan wajib diisi ya.';
      render();
      return;
    }

    localStorage.setItem('mimi_cust_name', w.customer_name);
    if (w.customer_phone) localStorage.setItem('mimi_cust_phone', w.customer_phone);

    S.err = '';
    try {
      const payload = {
        action: 'create',
        service_type: w.svc,
        pickup_time: w.time,
        customer_name: w.customer_name,
        customer_phone: w.customer_phone,
        customer_note: w.customer_note,
        items: S.cart.map((ci) => ({
          menu_id: ci.menu_id,
          quantity: ci.quantity,
          addons: (ci.addons || []).map((a) => ({ addon_id: a.addon_id, quantity: a.quantity })),
        })),
      };
      const res = await Api.post('api/orders.php', payload);
      w.order = res.order;
      rememberCode(res.order.order_code);
      S.cart = [];
      w.step = 5;
      await loadCustomerOrders(true);
      render();
    } catch (err) {
      S.err = err.message;
      render();
    }
  }

  async function selectPaymentMethod(method) {
    const w = S.wizard;
    if (!w || !w.order) return;
    w.order.payment_method = method;
    S.err = '';
    render();
  }

  async function submitPayment() {
    const w = S.wizard;
    if (!w || !w.order) return;
    if (!w.order.payment_method) {
      S.err = 'Silakan pilih metode pembayaran.';
      render();
      return;
    }

    const fd = new FormData();
    fd.append('action', 'pay');
    fd.append('order_id', String(w.order.id));
    fd.append('payment_method', w.order.payment_method);
    const proofInput = $('#qris-proof');
    if (w.order.payment_method === 'QRIS' && proofInput && proofInput.files && proofInput.files[0]) {
      fd.append('payment_proof', proofInput.files[0]);
    }

    try {
      const res = await Api.post('api/orders.php', fd);
      w.order = res.order;
      w.step = 6;
      await loadCustomerOrders(true);
      render();
    } catch (err) {
      S.err = err.message;
      render();
    }
  }

  async function resumePayment(orderId) {
    const ord = S.customerOrders.find((o) => o.id === orderId);
    if (!ord) return;
    S.err = '';
    S.wizard = {
      step: 5,
      menu: null,
      qty: 1,
      addons: {},
      svc: ord.service_type,
      time: ord.pickup_time,
      customer_name: ord.customer_name,
      customer_phone: ord.customer_phone || '',
      customer_note: ord.customer_note || '',
      order: { ...ord },
    };
    render();
  }

  async function markOrderSeen(orderId) {
    try {
      await Api.post('api/orders.php', { action: 'mark_seen', order_id: orderId });
      await loadCustomerOrders();
    } catch (err) {
      showToast(err.message);
    }
  }

  // =========================================================================
  // KITCHEN, ADMIN & STAFF ACTIONS
  // =========================================================================
  async function kitchenAdvance(orderId) {
    try {
      const res = await Api.post('api/orders.php', { action: 'kitchen_next', order_id: orderId });
      showToast(res.message || 'Status diperbarui');
      await loadKitchenOrders();
    } catch (err) {
      showToast(err.message);
    }
  }

  async function confirmPayment(orderId, decision) {
    try {
      const res = await Api.post('api/orders.php', {
        action: 'confirm_payment',
        order_id: orderId,
        decision,
      });
      showToast(res.message);
      await loadAdminOrders();
    } catch (err) {
      showToast(err.message);
    }
  }

  async function toggleMenuOrAddon(type, id) {
    try {
      await Api.post('api/menus.php', { type, action: 'toggle', id });
      await loadMenus();
      render();
    } catch (err) {
      showToast(err.message);
    }
  }

  function openCrudModal(type, mode, item = null) {
    S.err = '';
    S.crudModal = {
      type,
      mode,
      item: item
        ? { ...item }
        : {
            id: 0,
            name: '',
            description: '',
            price: '',
            category: 'Seblak',
            emoji: type === 'menus' ? '🍲' : '✨',
            image_path: null,
            is_active: 1,
          },
      remove_image: false,
    };
    render();
  }

  async function submitCrudModal(e) {
    if (e) e.preventDefault();
    const cm = S.crudModal;
    if (!cm) return;
    const name = ($('#crud-name')?.value || '').trim();
    const price = Number($('#crud-price')?.value || 0);
    const desc = ($('#crud-desc')?.value || '').trim();
    const cat = ($('#crud-cat')?.value || 'Seblak').trim();
    const emoji = cm.item.emoji || (cm.type === 'menus' ? '🍲' : '✨');
    const fileInput = $('#crud-file');

    cm.item.name = name;
    cm.item.price = price > 0 ? price : '';
    if (cm.type === 'menus') {
      cm.item.description = desc;
      cm.item.category = cat;
    }

    if (!name || !(price > 0)) {
      S.err = 'Nama wajib diisi dan harga harus lebih dari Rp0.';
      render();
      return;
    }

    const fd = new FormData();
    fd.append('type', cm.type);
    fd.append('action', cm.mode);
    if (cm.mode === 'update') fd.append('id', String(cm.item.id));
    fd.append('name', name);
    fd.append('price', String(price));
    fd.append('emoji', emoji);
    fd.append('is_active', String(cm.item.is_active ? 1 : 0));
    if (cm.type === 'menus') {
      fd.append('description', desc);
      fd.append('category', cat);
    }
    if (cm.remove_image) fd.append('remove_image', '1');
    if (fileInput && fileInput.files && fileInput.files[0]) {
      fd.append('image', fileInput.files[0]);
    }

    try {
      const res = await Api.post('api/menus.php', fd);
      S.crudModal = null;
      S.err = '';
      showToast(res.message || 'Tersimpan! 💾');
      await loadMenus();
      render();
    } catch (err) {
      S.err = err.message;
      render();
    }
  }

  async function deleteCrudItem(type, id, name) {
    if (!window.confirm(`Hapus "${name}" secara permanen? Riwayat pesanan lama tetap aman.`)) return;
    try {
      await Api.post('api/menus.php', { type, action: 'delete', id });
      showToast('Item berhasil dihapus.');
      await loadMenus();
      render();
    } catch (err) {
      showToast(err.message);
    }
  }

  async function saveSettings(e) {
    if (e) e.preventDefault();
    const fd = new FormData();
    fd.append('store_name', ($('#set-name')?.value || '').trim());
    fd.append('store_tagline', ($('#set-tagline')?.value || '').trim());
    fd.append('store_address', ($('#set-addr')?.value || '').trim());
    fd.append('open_time', $('#set-open')?.value || '10:00');
    fd.append('close_time', $('#set-close')?.value || '21:00');
    fd.append('max_orders_per_slot', String(Number($('#set-max')?.value || 3)));
    fd.append('timezone', $('#set-tz')?.value || 'auto');
    fd.append('qris_note', ($('#set-qris-note')?.value || '').trim());
    if (S.removeQris) fd.append('remove_qris_image', '1');
    const qrisInput = $('#set-qris-file');
    if (qrisInput && qrisInput.files && qrisInput.files[0]) {
      fd.append('qris_image', qrisInput.files[0]);
    }

    try {
      const res = await Api.post('api/settings.php', fd);
      S.settings = res.settings;
      S.removeQris = false;
      showToast(res.message);
      render();
    } catch (err) {
      showToast(err.message);
    }
  }

  async function changePassword(e) {
    if (e) e.preventDefault();
    try {
      const res = await Api.post('api/auth.php', {
        action: 'change_password',
        old_password: $('#pw-old')?.value || '',
        new_password: $('#pw-new')?.value || '',
      });
      if ($('#pw-old')) $('#pw-old').value = '';
      if ($('#pw-new')) $('#pw-new').value = '';
      showToast(res.message);
    } catch (err) {
      showToast(err.message);
    }
  }

  async function createStaffUser(e) {
    if (e) e.preventDefault();
    try {
      const res = await Api.post('api/users.php', {
        action: 'create',
        username: ($('#st-user')?.value || '').trim(),
        display_name: ($('#st-name')?.value || '').trim(),
        role: $('#st-role')?.value || 'dapur',
        password: $('#st-pass')?.value || '',
      });
      if ($('#st-user')) $('#st-user').value = '';
      if ($('#st-name')) $('#st-name').value = '';
      if ($('#st-pass')) $('#st-pass').value = '';
      showToast(res.message);
      await loadStaffUsers();
    } catch (err) {
      showToast(err.message);
    }
  }

  async function submitResetStaffPw(e) {
    if (e) e.preventDefault();
    const rm = S.resetPwModal;
    if (!rm) return;
    try {
      const res = await Api.post('api/users.php', {
        action: 'reset_password',
        id: rm.id,
        password: $('#reset-pw-val')?.value || '',
      });
      S.resetPwModal = null;
      showToast(res.message);
      render();
    } catch (err) {
      S.err = err.message;
      render();
    }
  }

  async function deleteStaffUser(id, username) {
    if (!window.confirm(`Hapus akun staff "${username}"?`)) return;
    try {
      const res = await Api.post('api/users.php', { action: 'delete', id });
      showToast(res.message);
      await loadStaffUsers();
    } catch (err) {
      showToast(err.message);
    }
  }

  // =========================================================================
  // VIEWS
  // =========================================================================
  function renderReadyBanners() {
    return S.customerOrders
      .filter((o) => o.kitchen_status === 2 && !o.customer_seen)
      .map(
        (o) => `<div class="card c1 row sp">
          <span>🔔 Pesanan <b>${esc(o.order_code)}</b> sudah siap, silakan diambil!</span>
          <button class="btn g sm" data-act="seen" data-id="${o.id}">Oke</button>
        </div>`
      )
      .join('');
  }

  function renderCustomerView() {
    if (S.tab === 'orders') {
      const list = S.customerOrders;
      return `
        <div class="row sp wrap" style="margin-bottom:8px">
          <h2>Pesanan Saya 🧾</h2>
          <div class="row" style="gap:6px;flex:1;max-width:260px">
            <input id="order-search" placeholder="Lacak kode (mis. MM101)" value="${esc(S.orderSearch)}" style="margin:0;padding:8px 12px;font-size:13px">
            <button class="btn sm s" data-act="search-order">Cari</button>
          </div>
        </div>
        ${
          list.length
            ? list
                .map(
                  (o) => `<div class="card">
                    <div class="row sp">
                      <b class="b">${esc(o.order_code)} · ${esc(o.customer_name)}</b>
                      ${chipPayStatus(o.payment_status)}
                    </div>
                    <div style="margin:6px 0">${formatOrderItemsSummary(o)}</div>
                    ${o.customer_note ? `<div class="note-box">📝 ${esc(o.customer_note)}</div>` : ''}
                    <small style="color:var(--soft);display:block;margin-top:6px">
                      ${esc(o.order_date)} · ${esc(o.service_type)} · jam ${esc(o.pickup_time)} ${o.payment_method ? '· ' + esc(o.payment_method) : ''}
                    </small>
                    <div class="row sp wrap" style="margin-top:10px">
                      <span class="chip ${o.kitchen_status === 2 ? 'ok' : o.kitchen_status === 1 ? 'wa' : ''}">Dapur: ${esc(o.kitchen_label)}</span>
                      <div class="row" style="gap:6px">
                        ${
                          o.payment_status === 'Menunggu Pembayaran'
                            ? `<button class="btn sm" data-act="resume-pay" data-id="${o.id}">Bayar</button>`
                            : ''
                        }
                        <a class="btn sm s" href="receipt.php?code=${encodeURIComponent(o.order_code)}" target="_blank">🧾 Struk</a>
                        <span class="price">${rp(o.total)}</span>
                      </div>
                    </div>
                  </div>`
                )
                .join('')
            : `<div class="empty"><span>🫧</span>${
                S.orderSearch ? 'Pesanan tidak ditemukan.' : 'Belum ada pesanan di perangkat ini. Yuk pesan sekarang!'
              }</div>`
        }
      `;
    }

    const cats = ['Semua', ...new Set(S.menus.map((m) => m.category || 'Seblak'))];
    const q = S.menuSearch.trim().toLowerCase();
    const filtered = S.menus.filter((m) => {
      const okCat = S.menuCat === 'Semua' || (m.category || 'Seblak') === S.menuCat;
      const okQ = !q || m.name.toLowerCase().includes(q) || (m.description || '').toLowerCase().includes(q);
      return okCat && okQ;
    });

    return `
      <h2>Mau makan apa hari ini? 😋</h2>
      <input id="menu-search" placeholder="🔍 Cari seblak, mie jebew, paket..." value="${esc(S.menuSearch)}">
      <div class="tabs">
        ${cats.map((c) => `<button class="${S.menuCat === c ? 'on' : ''}" data-act="cat" data-val="${esc(c)}">${esc(c)}</button>`).join('')}
      </div>
      ${
        filtered.length
          ? filtered
              .map(
                (m, i) => `<div class="card row">
                  ${itemThumb(m, i)}
                  <div class="m">
                    <b class="b">${esc(m.name)}</b>
                    <small>${esc(m.description)}</small>
                    <div class="row wrap" style="gap:6px;margin-top:3px">
                      <span class="price">${rp(m.price)}</span>
                      <span class="chip">${esc(m.category)}</span>
                    </div>
                  </div>
                  ${
                    m.is_active
                      ? `<button class="btn" data-act="start-order" data-id="${m.id}">Pesan</button>`
                      : `<span class="chip no">Habis</span>`
                  }
                </div>`
              )
              .join('')
          : `<div class="empty"><span>🍽️</span>Menu tidak ditemukan</div>`
      }
      <div class="store-footer">
        <div>${esc(S.settings.store_name)} · ${esc(S.settings.store_address || '')}</div>
        <div style="margin-top:4px">Jam Buka ${esc(S.settings.open_time)} – ${esc(S.settings.close_time)}</div>
      </div>
    `;
  }

  function renderCartBar() {
    if (S.role !== 'cust' || !S.cart.length || S.wizard) return '';
    const count = S.cart.reduce((s, c) => s + c.quantity, 0);
    return `<div class="cart-bar" data-act="open-cart">
      <b>🛒 ${count} item di keranjang</b>
      <b>${rp(cartGrandTotal())} · Checkout →</b>
    </div>`;
  }

  function renderWizardSheet() {
    const w = S.wizard;
    if (!w) return '';
    const st = w.step;
    let h = `<div class="dots">${[1, 2, 3, 4, 5].map((i) => `<i class="${i <= Math.min(st, 5) ? 'on' : ''}"></i>`).join('')}</div>`;
    const errHtml = S.err ? `<div class="err">🥺 ${esc(S.err)}</div>` : '';

    if (st === 1) {
      h += `
        <h2>Makan di mana nih?</h2>
        <div class="pick">
          <button class="${w.svc === 'Dine-in' ? 'on' : ''}" data-act="pick-svc" data-val="Dine-in"><span>🍽️</span>Dine-in</button>
          <button class="${w.svc === 'Takeaway' ? 'on' : ''}" data-act="pick-svc" data-val="Takeaway"><span>🛍️</span>Takeaway</button>
        </div>
        ${errHtml}
        <button class="btn w" data-act="wiz-next">Lanjut</button>
        <button class="btn r w" data-act="wiz-close">Batal</button>
      `;
    } else if (st === 2) {
      const open = S.settings.open_time || '10:00';
      const close = S.settings.close_time || '21:00';
      const maxSlot = Number(S.settings.max_orders_per_slot || 3);
      const chips = buildSuggestedTimes();
      h += `
        <h2>${w.svc === 'Dine-in' ? 'Jam kedatangan ⏰' : 'Jam pengambilan ⏰'}</h2>
        <small style="color:var(--soft)">Jam operasional ${esc(open)} - ${esc(close)} · Maks ${maxSlot} pesanan/jam</small>
        ${
          chips.length
            ? `<div class="slot-grid">
                ${chips
                  .map((t) => {
                    const used = S.slots[t] || 0;
                    const full = used >= maxSlot;
                    return `<button class="slot-chip ${w.time === t ? 'on' : ''} ${full ? 'full' : ''}" ${full ? 'disabled' : ''} data-act="pick-time" data-val="${t}">${t} (${used}/${maxSlot})</button>`;
                  })
                  .join('')}
              </div>`
            : ''
        }
        <label class="lbl">Atau pilih jam spesifik:</label>
        <input id="tm" type="time" value="${esc(w.time)}">
        ${errHtml}
        <button class="btn w" data-act="wiz-next">${w.menu ? 'Lanjut Pilih Topping' : 'Lihat Keranjang'}</button>
        <button class="btn s w" data-act="wiz-back">Kembali</button>
      `;
    } else if (st === 3) {
      if (!w.menu) {
        w.step = 4;
        return renderWizardSheet();
      }
      const hasAddon = S.addons.some((a) => (w.addons[a.id] || 0) > 0);
      h += `
        <h2>Topping untuk ${esc(w.menu.name)} ✨</h2>
        ${S.addons
          .map(
            (a, i) => `<div class="card row" style="margin:8px 0">
              ${itemThumb(a, i + 2, true)}
              <div class="m"><b class="b">${esc(a.name)}</b><span class="price">${rp(a.price)}</span></div>
              ${
                a.is_active
                  ? `<div class="q">
                      <button data-act="ad-qty" data-id="${a.id}" data-delta="-1">-</button>
                      <b>${w.addons[a.id] || 0}</b>
                      <button data-act="ad-qty" data-id="${a.id}" data-delta="1">+</button>
                    </div>`
                  : `<span class="chip no">Habis</span>`
              }
            </div>`
          )
          .join('')}
        <button class="btn w" data-act="wiz-next">${hasAddon ? 'Simpan ke Ringkasan' : 'Lewati & Lanjut'}</button>
        <button class="btn s w" data-act="wiz-back">Kembali</button>
      `;
    } else if (st === 4) {
      h += `
        <h2>Cek pesananmu 🧸</h2>
        <div class="card">
          ${S.cart
            .map(
              (ci, idx) => `<div style="${idx > 0 ? 'border-top:1px dashed var(--line);padding-top:8px;margin-top:8px' : ''}">
                <div class="row sp">
                  <b class="b">${esc(ci.emoji)} ${esc(ci.name)}</b>
                  <div class="q">
                    <button data-act="cart-qty" data-idx="${idx}" data-delta="-1">-</button>
                    <b>${ci.quantity}</b>
                    <button data-act="cart-qty" data-idx="${idx}" data-delta="1">+</button>
                  </div>
                </div>
                ${(ci.addons || [])
                  .map(
                    (a) => `<div class="row sp" style="font-size:13px;color:var(--soft);margin-top:3px">
                      <span>+ ${esc(a.emoji)} ${esc(a.name)} x${a.quantity}</span>
                      <span>${rp(a.unit_price * a.quantity)}</span>
                    </div>`
                  )
                  .join('')}
                <div class="row sp" style="font-size:13px;margin-top:4px">
                  <span style="color:var(--soft)">Subtotal item</span>
                  <b>${rp(cartItemTotal(ci))}</b>
                </div>
              </div>`
            )
            .join('')}
          <div style="margin-top:10px;color:var(--soft);font-size:13px">${esc(w.svc)} · jam ${esc(w.time)}</div>
          <div class="tot"><span>Total</span><span>${rp(cartGrandTotal())}</span></div>
        </div>
        <label class="lbl">Nama Pemesan *</label>
        <input id="cust-name" placeholder="Contoh: Rina" value="${esc(w.customer_name)}">
        <label class="lbl">No. WhatsApp / HP (opsional)</label>
        <input id="cust-phone" placeholder="Contoh: 08123456789" value="${esc(w.customer_phone)}">
        <label class="lbl">Catatan / Level Pedas (opsional)</label>
        <input id="cust-note" placeholder="Contoh: Level 3, kuah kental, tanpa seledri" value="${esc(w.customer_note)}">
        ${errHtml}
        <button class="btn w" data-act="confirm-order">Konfirmasi Pesanan</button>
        <button class="btn b w" data-act="add-more">+ Tambah Menu Lain</button>
        <button class="btn r w" data-act="wiz-close">Tutup</button>
      `;
    } else if (st === 5) {
      const o = w.order;
      const qrisImg = S.settings.qris_image_path || '';
      h += `
        <h2>Bayar yuk 💸</h2>
        <div class="card">
          <div class="row sp"><span>Kode <b>${esc(o.order_code)}</b></span><span class="price">${rp(o.total)}</span></div>
        </div>
        <div class="pick">
          <button class="${o.payment_method === 'QRIS' ? 'on' : ''}" data-act="pick-pay" data-val="QRIS"><span>📱</span>QRIS</button>
          <button class="${o.payment_method === 'Tunai' ? 'on' : ''}" data-act="pick-pay" data-val="Tunai"><span>💵</span>Tunai</button>
        </div>
        ${
          o.payment_method === 'QRIS'
            ? `<div class="card" style="text-align:center">
                ${
                  qrisImg
                    ? `<div>Scan QRIS di bawah ini sejumlah <b>${rp(o.total)}</b></div>
                       <img class="qris-img" src="${esc(qrisImg)}" alt="QRIS Warung">
                       ${S.settings.qris_note ? `<small style="color:var(--soft);display:block">${esc(S.settings.qris_note)}</small>` : ''}`
                    : `<div style="color:var(--soft);font-size:13px">Gambar QRIS warung belum diunggah oleh admin. Silakan bayar sesuai arahan kasir atau pilih <b>Tunai</b>.</div>`
                }
                <label class="lbl" style="text-align:left;margin-top:12px">Unggah Bukti Pembayaran QRIS (opsional)</label>
                <input id="qris-proof" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
              </div>`
            : o.payment_method === 'Tunai'
              ? `<div class="card">Bayar langsung di kasir sesuai jam <b>${esc(o.pickup_time)}</b>. Sebutkan kode <b>${esc(o.order_code)}</b> ya!</div>`
              : ''
        }
        ${errHtml}
        <button class="btn w" data-act="submit-pay">${
          o.payment_method === 'QRIS'
            ? 'Saya Sudah Membayar'
            : o.payment_method === 'Tunai'
              ? 'Konfirmasi Pembayaran Tunai'
              : 'Lanjut'
        }</button>
        <button class="btn s w" data-act="wiz-close">Bayar Nanti</button>
      `;
    } else if (st === 6) {
      const o = w.order;
      h += `
        <div class="empty">
          <span>🎉</span>
          <h2>Pesanan diterima!</h2>
          <p>${
            o.payment_method === 'QRIS'
              ? 'Pembayaran QRIS sedang dikonfirmasi oleh kasir.'
              : 'Silakan bayar tunai di kasir saat datang.'
          }<br>Kode Pesanan: <b style="font-size:18px">${esc(o.order_code)}</b></p>
        </div>
        <a class="btn g w" href="receipt.php?code=${encodeURIComponent(o.order_code)}" target="_blank">🧾 Lihat & Cetak Struk</a>
        <button class="btn w" data-act="wiz-finish">Lihat Pesanan Saya</button>
      `;
    }

    return `<div class="ov"><div class="sheet">${h}</div></div>`;
  }

  function renderStaffLoginView() {
    return `
      <form class="card login-card" id="form-login">
        <h2>Login Portal Staff 🔐</h2>
        <p style="color:var(--soft);font-size:13px;margin:4px 0 10px">
          Masuk menggunakan akun Dapur atau Kasir/Admin yang terdaftar.
        </p>
        <label class="lbl">Username</label>
        <input id="login-u" autocomplete="username" placeholder="Masukkan username">
        <label class="lbl">Password</label>
        <input id="login-p" type="password" autocomplete="current-password" placeholder="Masukkan password">
        ${S.err ? `<div class="err">🥺 ${esc(S.err)}</div>` : ''}
        <button class="btn w" type="submit">Masuk</button>
        <a class="btn s w" href="index.php">← Kembali ke Halaman Pelanggan</a>
      </form>
    `;
  }

  function renderKitchenView() {
    const activeCount = S.kitchenOrders.filter((o) => o.kitchen_status < 3).length;
    const filtered =
      S.kitchenTab === 'done'
        ? S.kitchenOrders.filter((o) => o.kitchen_status >= 2)
        : S.kitchenOrders.filter((o) => o.kitchen_status < 3);

    return `
      <div class="row sp wrap">
        <div>
          <h2>Layar Dapur 👩‍🍳</h2>
          <small style="color:var(--soft)">Diurutkan dari jam terdekat · ${activeCount} antrean aktif</small>
        </div>
        <button class="btn sm s" data-act="refresh-now">🔄 Segarkan</button>
      </div>
      <div class="tabs">
        <button class="${S.kitchenTab === 'active' ? 'on' : ''}" data-act="ktab" data-val="active">Antrean Aktif</button>
        <button class="${S.kitchenTab === 'done' ? 'on' : ''}" data-act="ktab" data-val="done">Siap & Selesai</button>
      </div>
      ${
        filtered.length
          ? `<div class="grid-2">${filtered
              .map(
                (o) => `<div class="card">
                  <div class="row sp">
                    <b class="b">⏰ ${esc(o.pickup_time)} · ${esc(o.order_code)}</b>
                    <span class="chip ${o.service_type === 'Dine-in' ? '' : 'wa'}">${esc(o.service_type)}</span>
                  </div>
                  <div style="font-size:13px;color:var(--soft);margin:2px 0 6px">
                    Pemesan: <b>${esc(o.customer_name)}</b>${o.customer_phone ? ' (' + esc(o.customer_phone) + ')' : ''} · ${chipPayStatus(o.payment_status)}
                  </div>
                  <div style="margin:6px 0">${formatOrderItemsSummary(o)}</div>
                  ${o.customer_note ? `<div class="note-box">📝 ${esc(o.customer_note)}</div>` : ''}
                  <div class="row sp" style="margin-top:10px">
                    <span class="chip ${o.kitchen_status === 2 ? 'ok' : o.kitchen_status === 1 ? 'wa' : o.kitchen_status === 3 ? 'sk' : ''}">${esc(o.kitchen_label)}</span>
                    <button class="btn ${o.kitchen_status === 2 ? 'b' : 'g'}" ${o.kitchen_status >= 3 ? 'disabled' : ''} data-act="kitchen-next" data-id="${o.id}">
                      ${o.kitchen_status === 0 ? 'Mulai Proses' : o.kitchen_status === 1 ? 'Tandai Siap' : o.kitchen_status === 2 ? 'Selesai Diambil' : 'Selesai'}
                    </button>
                  </div>
                </div>`
              )
              .join('')}</div>`
          : `<div class="empty"><span>😴</span>Belum ada pesanan di daftar ini.</div>`
      }
      <button class="btn s w" data-act="logout">Keluar (${esc(S.user?.display_name || '')})</button>
    `;
  }

  function renderRevenueSvgChart(series) {
    if (!series || !series.length) return '';
    const maxVal = Math.max(1000, ...series.map((d) => d.revenue));
    const w = 640;
    const h = 160;
    const padX = 24;
    const padY = 20;
    const plotW = w - padX * 2;
    const plotH = h - padY * 2;
    const barW = Math.max(8, Math.min(34, plotW / series.length - 4));

    const bars = series
      .map((d, i) => {
        const x = padX + (i + 0.5) * (plotW / series.length) - barW / 2;
        const bh = Math.max(3, (d.revenue / maxVal) * plotH);
        const y = padY + plotH - bh;
        const label = d.date.slice(5);
        const showLabel = series.length <= 10 || i % Math.ceil(series.length / 7) === 0 || i === series.length - 1;
        return `<g>
          <rect x="${x.toFixed(1)}" y="${y.toFixed(1)}" width="${barW.toFixed(1)}" height="${bh.toFixed(1)}" rx="6" fill="${d.revenue > 0 ? '#ff8fb8' : '#f1e3ef'}">
            <title>${d.date}: ${rp(d.revenue)} (${d.orders} pesanan)</title>
          </rect>
          ${showLabel ? `<text x="${(x + barW / 2).toFixed(1)}" y="${h - 3}" text-anchor="middle" font-size="10" fill="#8d7f9a">${label}</text>` : ''}
        </g>`;
      })
      .join('');

    return `<svg viewBox="0 0 ${w} ${h}" style="width:100%;height:auto;display:block;margin-top:8px">${bars}</svg>`;
  }

  function renderAdminView() {
    const t = S.atab;
    let body = '';

    if (t === 'bayar') {
      const list = S.adminOrders;
      body = `
        <div class="row sp wrap" style="margin-bottom:8px">
          <div class="tabs" style="margin:0">
            <button class="${S.payFilter === 'pending' ? 'on' : ''}" data-act="pay-filter" data-val="pending">Menunggu Konfirmasi</button>
            <button class="${S.payFilter === 'all' ? 'on' : ''}" data-act="pay-filter" data-val="all">Semua Pesanan</button>
          </div>
          <div class="row" style="gap:6px">
            <input id="pay-search" placeholder="Cari kode / nama..." value="${esc(S.paySearch)}" style="margin:0;padding:8px 12px;font-size:13px;width:180px">
            <button class="btn sm s" data-act="search-admin">Cari</button>
          </div>
        </div>
        ${
          list.length
            ? `<div class="grid-2">${list
                .map(
                  (o) => `<div class="card">
                    <div class="row sp"><b class="b">${esc(o.order_code)} · ${esc(o.customer_name)}</b>${chipPayStatus(o.payment_status)}</div>
                    ${o.customer_phone ? `<small style="color:var(--soft)">WA/HP: ${esc(o.customer_phone)}</small>` : ''}
                    <div style="margin:6px 0">${formatOrderItemsSummary(o)}</div>
                    ${o.customer_note ? `<div class="note-box">📝 ${esc(o.customer_note)}</div>` : ''}
                    <small style="color:var(--soft);display:block;margin-top:4px">${esc(o.order_date)} · jam ${esc(o.pickup_time)} · ${esc(o.service_type)} · ${esc(o.payment_method || 'Belum pilih')}</small>
                    ${
                      o.payment_proof_path
                        ? `<div style="margin-top:8px">
                            <small style="color:var(--soft)">Bukti Transfer QRIS:</small>
                            <a href="${esc(o.payment_proof_path)}" target="_blank">
                              <img class="proof-thumb" src="${esc(o.payment_proof_path)}" alt="Bukti Bayar">
                            </a>
                          </div>`
                        : ''
                    }
                    <div class="row sp" style="margin-top:8px">
                      <span class="price">${rp(o.total)}</span>
                      <a class="btn sm s" href="receipt.php?code=${encodeURIComponent(o.order_code)}" target="_blank">🧾 Struk</a>
                    </div>
                    ${
                      o.payment_status !== 'Lunas' && o.payment_status !== 'Ditolak'
                        ? `<div class="row wrap" style="margin-top:8px">
                            <button class="btn sm g" data-act="conf-pay" data-id="${o.id}" data-dec="approve">✅ Konfirmasi Lunas</button>
                            <button class="btn sm r" data-act="conf-pay" data-id="${o.id}" data-dec="reject">❌ Tolak</button>
                          </div>`
                        : ''
                    }
                  </div>`
                )
                .join('')}</div>`
            : `<div class="empty"><span>🌈</span>Belum ada pembayaran yang menunggu konfirmasi.</div>`
        }
      `;
    } else if (t === 'menu') {
      const renderList = (type, title, items) => `
        <div class="row sp" style="margin-top:14px;margin-bottom:6px">
          <h3>${title}</h3>
          <button class="btn sm" data-act="open-crud" data-type="${type}" data-mode="create">+ Tambah</button>
        </div>
        <div class="grid-2">
          ${items
            .map(
              (m, idx) => `<div class="card row">
                ${itemThumb(m, idx, true)}
                <div class="m">
                  <b>${esc(m.name)}</b>
                  <small>${type === 'menus' ? esc(m.category) + ' · ' + esc(m.description) : 'Topping tambahan'}</small>
                  <span class="price">${rp(m.price)}</span>
                </div>
                <div style="display:flex;flex-direction:column;gap:5px;align-items:flex-end">
                  <button class="btn sm ${m.is_active ? 'g' : 's'}" data-act="tog-item" data-type="${type}" data-id="${m.id}">${m.is_active ? 'Aktif' : 'Nonaktif'}</button>
                  <div class="row" style="gap:4px">
                    <button class="btn sm b" data-act="open-crud" data-type="${type}" data-mode="edit" data-id="${m.id}">Edit</button>
                    <button class="btn sm r" data-act="del-item" data-type="${type}" data-id="${m.id}" data-name="${esc(m.name)}">Hapus</button>
                  </div>
                </div>
              </div>`
            )
            .join('')}
        </div>
      `;
      body = renderList('menus', 'Menu & Paket 🍲', S.menus) + renderList('addons', 'Topping / Add-on ✨', S.addons);
    } else if (t === 'lap') {
      const rep = S.report;
      const csvHref =
        `api/reports.php?period=${encodeURIComponent(S.period)}&format=csv` +
        (S.period === 'custom'
          ? `&start_date=${encodeURIComponent(S.customStart)}&end_date=${encodeURIComponent(S.customEnd)}`
          : '');

      let repBody = `<div class="empty"><span>⏳</span>Memuat laporan...</div>`;
      if (rep) {
        const sm = rep.summary;
        const pc = sm.lunas_count > 0 ? Math.round((sm.qris_count / sm.lunas_count) * 100) : 0;
        repBody = `
          <div class="stat">
            <div class="card c0"><b>${sm.lunas_count}</b><small>Pesanan Lunas</small></div>
            <div class="card c1"><b>${rp(sm.total_revenue)}</b><small>Total Pendapatan</small></div>
            <div class="card c2"><b>${rp(sm.avg_order_value)}</b><small>Rata-rata Order</small></div>
            <div class="card c3"><b>${sm.dinein_count} / ${sm.takeaway_count}</b><small>Dine-in / Takeaway</small></div>
          </div>

          <div class="card">
            <div class="row sp">
              <b class="b">Grafik Pendapatan (${esc(rep.start_date)} s/d ${esc(rep.end_date)})</b>
              <small style="color:var(--soft)">${sm.pending_count} pending · ${sm.ditolak_count} ditolak</small>
            </div>
            ${renderRevenueSvgChart(rep.daily_series)}
          </div>

          <div class="grid-2">
            <div class="card">
              <b class="b">🏆 Menu Terlaris</b>
              ${
                rep.top_menus.length
                  ? rep.top_menus
                      .slice(0, 5)
                      .map(
                        (m, idx) => `<div class="row sp" style="margin-top:8px;font-size:14px">
                          <span>${idx + 1}. ${esc(m.name)} (${m.qty} porsi)</span>
                          <b>${rp(m.revenue)}</b>
                        </div>`
                      )
                      .join('')
                  : '<small style="color:var(--soft);display:block;margin-top:6px">Belum ada data</small>'
              }
            </div>

            <div class="card">
              <b class="b">💳 Rasio Metode Pembayaran</b>
              <div class="row sp" style="margin-top:10px;font-size:14px">
                <span>📱 QRIS ${pc}% (${sm.qris_count}x · ${rp(sm.qris_revenue)})</span>
                <span>💵 Tunai ${100 - pc}% (${sm.tunai_count}x · ${rp(sm.tunai_revenue)})</span>
              </div>
              <div class="bar"><i style="width:${pc}%"></i></div>
              <div style="margin-top:12px">
                <b class="b">✨ Topping Terlaris</b>
                ${
                  rep.top_addons.length
                    ? rep.top_addons
                        .slice(0, 3)
                        .map(
                          (a) =>
                            `<div class="row sp" style="font-size:13px;margin-top:4px"><span>${esc(a.name)} (x${a.qty})</span><span>${rp(a.revenue)}</span></div>`
                        )
                        .join('')
                    : '<small style="color:var(--soft);display:block;margin-top:4px">Belum ada data</small>'
                }
              </div>
            </div>
          </div>

          <div class="card">
            <b class="b">Riwayat Transaksi Lunas (${rep.transactions.length})</b>
            ${
              rep.transactions.length
                ? `<div class="tbl-wrap" style="margin-top:8px">
                    <table class="tbl">
                      <thead><tr><th>Kode</th><th>Tanggal</th><th>Pemesan</th><th>Layanan</th><th>Bayar</th><th>Total</th><th class="no-print">Struk</th></tr></thead>
                      <tbody>
                        ${rep.transactions
                          .map(
                            (tr) => `<tr>
                              <td><b>${esc(tr.order_code)}</b></td>
                              <td>${esc(tr.order_date)} ${esc(tr.pickup_time)}</td>
                              <td>${esc(tr.customer_name)}</td>
                              <td>${esc(tr.service_type)}</td>
                              <td>${esc(tr.payment_method || '-')}</td>
                              <td><b>${rp(tr.total)}</b></td>
                              <td class="no-print"><a href="receipt.php?code=${encodeURIComponent(tr.order_code)}" target="_blank">Cetak</a></td>
                            </tr>`
                          )
                          .join('')}
                      </tbody>
                    </table>
                  </div>`
                : '<div class="empty"><span>📭</span>Belum ada transaksi lunas pada periode ini.</div>'
            }
          </div>
        `;
      }

      body = `
        <div class="row sp wrap no-print" style="margin-bottom:8px">
          <div class="tabs" style="margin:0">
            ${[
              ['harian', 'Harian'],
              ['mingguan', 'Mingguan'],
              ['bulanan', 'Bulanan'],
              ['custom', 'Custom'],
            ]
              .map(([k, lbl]) => `<button class="${S.period === k ? 'on' : ''}" data-act="period" data-val="${k}">${lbl}</button>`)
              .join('')}
          </div>
          <div class="row" style="gap:6px">
            <a class="btn sm g" href="${csvHref}">📥 Export CSV</a>
            <button class="btn sm s" data-act="print-report">🖨️ Cetak</button>
          </div>
        </div>
        ${
          S.period === 'custom'
            ? `<div class="card row wrap no-print" style="margin-bottom:10px">
                <div style="flex:1;min-width:130px"><label class="lbl" style="margin:0">Dari Tanggal</label><input id="rep-start" type="date" value="${esc(S.customStart)}"></div>
                <div style="flex:1;min-width:130px"><label class="lbl" style="margin:0">Sampai Tanggal</label><input id="rep-end" type="date" value="${esc(S.customEnd)}"></div>
                <button class="btn sm" style="align-self:flex-end" data-act="apply-custom-rep">Terapkan</button>
              </div>`
            : ''
        }
        ${repBody}
      `;
    } else if (t === 'staff') {
      body = `
        <div class="grid-2">
          <div class="card">
            <h3>Daftar Akun Staff 👥</h3>
            ${S.staffUsers
              .map(
                (u) => `<div class="row sp" style="padding:10px 0;border-bottom:1px solid var(--line)">
                  <div>
                    <b>${esc(u.display_name)}</b> <span class="chip ${u.role === 'admin' ? '' : 'ok'}">${esc(u.role)}</span>
                    <div style="font-size:12px;color:var(--soft)">@${esc(u.username)}</div>
                  </div>
                  <div class="row" style="gap:5px">
                    <button class="btn sm b" data-act="open-reset-pw" data-id="${u.id}" data-name="${esc(u.username)}">Reset PW</button>
                    ${
                      S.user && u.id !== S.user.id
                        ? `<button class="btn sm r" data-act="del-staff" data-id="${u.id}" data-name="${esc(u.username)}">Hapus</button>`
                        : ''
                    }
                  </div>
                </div>`
              )
              .join('')}
          </div>

          <form class="card" id="form-new-staff">
            <h3>Tambah Akun Staff Baru ➕</h3>
            <label class="lbl">Username</label>
            <input id="st-user" placeholder="Contoh: kasir2">
            <label class="lbl">Nama Tampilan</label>
            <input id="st-name" placeholder="Contoh: Kasir Sore">
            <label class="lbl">Peran / Role</label>
            <select id="st-role">
              <option value="dapur">Dapur</option>
              <option value="admin">Kasir & Admin</option>
            </select>
            <label class="lbl">Password Awal</label>
            <input id="st-pass" type="password" placeholder="Minimal 4 karakter">
            <button class="btn w" type="submit">Buat Akun Staff</button>
          </form>
        </div>
      `;
    } else if (t === 'set') {
      const qrisImg = S.settings.qris_image_path || '';
      body = `
        <div class="grid-2">
          <form class="card" id="form-settings">
            <h3>Pengaturan Warung & QRIS ⚙️</h3>
            <label class="lbl">Nama Warung</label>
            <input id="set-name" value="${esc(S.settings.store_name)}">
            <label class="lbl">Tagline</label>
            <input id="set-tagline" value="${esc(S.settings.store_tagline || '')}">
            <label class="lbl">Alamat Warung</label>
            <input id="set-addr" value="${esc(S.settings.store_address || '')}">
            <div class="row">
              <div style="flex:1"><label class="lbl">Jam Buka</label><input id="set-open" type="time" value="${esc(S.settings.open_time)}"></div>
              <div style="flex:1"><label class="lbl">Jam Tutup</label><input id="set-close" type="time" value="${esc(S.settings.close_time)}"></div>
            </div>
            <small style="color:var(--soft);display:block;margin-top:4px">Mendukung jam normal maupun lewat tengah malam (mis. 17:00 – 02:00).</small>
            <label class="lbl">Zona Waktu</label>
            <select id="set-tz">
              ${[
                ['auto', 'Otomatis (Ikuti Perangkat / Browser)'],
                ['Asia/Jakarta', 'WIB — Indonesia Barat (Asia/Jakarta)'],
                ['Asia/Makassar', 'WITA — Indonesia Tengah (Asia/Makassar)'],
                ['Asia/Jayapura', 'WIT — Indonesia Timur (Asia/Jayapura)'],
              ]
                .map(([v, lbl]) => `<option value="${v}" ${(S.settings.timezone || 'auto') === v ? 'selected' : ''}>${lbl}</option>`)
                .join('')}
            </select>
            <label class="lbl">Kuota Pesanan per Jam</label>
            <input id="set-max" type="number" min="1" max="100" value="${esc(S.settings.max_orders_per_slot)}">
            <label class="lbl">Upload Gambar QRIS Warung</label>
            <input id="set-qris-file" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
            ${
              qrisImg
                ? `<div class="row sp" style="margin-top:8px">
                    <img src="${esc(qrisImg)}" alt="QRIS" style="width:56px;height:56px;border-radius:12px;object-fit:cover;border:1px solid var(--line)">
                    <button type="button" class="btn sm r" data-act="toggle-rm-qris">${S.removeQris ? 'QRIS akan dihapus' : 'Hapus Gambar QRIS'}</button>
                  </div>`
                : '<small style="color:var(--soft);display:block;margin-top:4px">Belum ada gambar QRIS diunggah.</small>'
            }
            <label class="lbl">Catatan QRIS untuk Pelanggan</label>
            <input id="set-qris-note" value="${esc(S.settings.qris_note || '')}" placeholder="Contoh: a.n. Seblak Teh Dewi">
            <button class="btn w" type="submit">Simpan Pengaturan</button>
          </form>

          <form class="card" id="form-password">
            <h3>Ubah Password Saya 🔐</h3>
            <small style="color:var(--soft)">Akun aktif: <b>${esc(S.user?.username)}</b> (${esc(S.user?.role)})</small>
            <label class="lbl">Password Lama</label>
            <input id="pw-old" type="password" placeholder="Password saat ini">
            <label class="lbl">Password Baru</label>
            <input id="pw-new" type="password" placeholder="Minimal 4 karakter">
            <button class="btn s w" type="submit">Perbarui Password</button>
          </form>
        </div>
      `;
    }

    return `
      <div class="row sp wrap" style="margin-bottom:4px">
        <h2 style="margin:0">Kasir &amp; Admin 🧁</h2>
        <a class="btn sm b no-print" href="qr.php">📱 Buat QR Pelanggan</a>
      </div>
      <div class="tabs no-print">
        ${[
          ['bayar', '💳 Pembayaran'],
          ['menu', '🍲 Kelola Menu'],
          ['lap', '📊 Laporan'],
          ['staff', '👥 Staff'],
          ['set', '⚙️ Pengaturan'],
        ]
          .map(([k, lbl]) => `<button class="${t === k ? 'on' : ''}" data-act="atab" data-val="${k}">${lbl}</button>`)
          .join('')}
      </div>
      ${body}
      <button class="btn s w no-print" data-act="logout">Keluar (${esc(S.user?.display_name || '')})</button>
    `;
  }

  function renderCrudModal() {
    const cm = S.crudModal;
    if (!cm) return '';
    const isMenu = cm.type === 'menus';
    const emojis = isMenu ? MENU_EMOJIS : ADDON_EMOJIS;
    const it = cm.item;
    return `<div class="ov">
      <form class="sheet" id="form-crud">
        <h2>${cm.mode === 'create' ? 'Tambah' : 'Edit'} ${isMenu ? 'Menu' : 'Add-on'} ✨</h2>
        <label class="lbl">Nama</label>
        <input id="crud-name" value="${esc(it.name)}" placeholder="Contoh: Seblak Tulang">
        <label class="lbl">Harga (Rp)</label>
        <input id="crud-price" type="number" min="100" value="${esc(it.price)}" placeholder="15000">
        ${
          isMenu
            ? `<label class="lbl">Kategori</label>
               <input id="crud-cat" value="${esc(it.category || 'Seblak')}" placeholder="Seblak / Mie / Paket / Minuman">
               <label class="lbl">Deskripsi</label>
               <input id="crud-desc" value="${esc(it.description || '')}" placeholder="Deskripsi singkat menu">`
            : ''
        }
        <label class="lbl">Pilih Ikon Emoji</label>
        <div class="emoji-grid">
          ${emojis.map((em) => `<button type="button" class="emoji-opt ${it.emoji === em ? 'on' : ''}" data-act="pick-emoji" data-val="${em}">${em}</button>`).join('')}
        </div>
        <label class="lbl">Upload Foto (opsional, JPG/PNG/WebP maks 2MB)</label>
        <input id="crud-file" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
        ${
          it.image_path
            ? `<div class="row sp" style="margin-top:8px">
                <img src="${esc(it.image_path)}" alt="preview" style="width:48px;height:48px;border-radius:12px;object-fit:cover">
                <button type="button" class="btn sm r" data-act="remove-img">${cm.remove_image ? 'Foto akan dihapus' : 'Hapus Foto'}</button>
              </div>`
            : ''
        }
        ${S.err ? `<div class="err">🥺 ${esc(S.err)}</div>` : ''}
        <button class="btn w" type="submit">Simpan</button>
        <button class="btn s w" type="button" data-act="close-crud">Batal</button>
      </form>
    </div>`;
  }

  function renderLoginModal() {
    if (!S.loginModal) return '';
    return `<div class="ov">
      <form class="sheet" id="form-login">
        <h2>Masuk Portal ${S.loginModal === 'dapur' ? 'Dapur 👩‍🍳' : 'Kasir & Admin 💖'}</h2>
        <label class="lbl">Username</label>
        <input id="login-u" autocomplete="username" placeholder="Masukkan username">
        <label class="lbl">Password</label>
        <input id="login-p" type="password" autocomplete="current-password" placeholder="Masukkan password">
        ${S.err ? `<div class="err">🥺 ${esc(S.err)}</div>` : ''}
        <button class="btn w" type="submit">Masuk</button>
        <button class="btn r w" type="button" data-act="close-login">Batal</button>
      </form>
    </div>`;
  }

  function renderResetPwModal() {
    const rm = S.resetPwModal;
    if (!rm) return '';
    return `<div class="ov">
      <form class="sheet" id="form-reset-pw">
        <h2>Reset Password Staff 🔐</h2>
        <small style="color:var(--soft)">Akun: <b>@${esc(rm.username)}</b></small>
        <label class="lbl">Password Baru</label>
        <input id="reset-pw-val" type="password" placeholder="Minimal 4 karakter">
        ${S.err ? `<div class="err">🥺 ${esc(S.err)}</div>` : ''}
        <button class="btn w" type="submit">Simpan Password Baru</button>
        <button class="btn s w" type="button" data-act="close-reset-pw">Batal</button>
      </form>
    </div>`;
  }

  // =========================================================================
  // RENDER & EVENT DELEGATION
  // =========================================================================
  function render() {
    const scrollX = window.scrollX;
    const scrollY = window.scrollY;
    const active = document.activeElement;
    const activeId = active && active.id ? active.id : null;
    const selStart = active && typeof active.selectionStart === 'number' ? active.selectionStart : null;
    const selEnd = active && typeof active.selectionEnd === 'number' ? active.selectionEnd : null;

    const app = $('#app');
    app.className = S.role === 'cust' || S.role === 'login' ? '' : 'wide';

    const openNow = isStoreOpenNow();
    let mainView = '';
    if (S.role === 'cust') {
      mainView = renderReadyBanners() + renderCustomerView();
    } else if (S.role === 'login') {
      mainView = renderStaffLoginView();
    } else if (S.role === 'dapur') {
      mainView = renderKitchenView();
    } else {
      mainView = renderAdminView();
    }

    const roleSwitcher =
      PORTAL !== 'pelanggan_only' && (PORTAL === 'customer' || S.role !== 'login')
        ? `<div class="roles no-print">
            ${[
              ['cust', '🧑 Pelanggan'],
              ['dapur', '👩‍🍳 Dapur'],
              ['admin', '💖 Kasir & Admin'],
            ]
              .map(([r, lbl]) => `<button class="${S.role === r ? 'on' : ''}" data-act="role" data-val="${r}">${lbl}</button>`)
              .join('')}
          </div>`
        : '';

    app.innerHTML = `
      <div class="hero">
        <div class="hero-top">
          <div>
            <h1>${esc(S.settings.store_name || 'Seblak Teh Dewi')}</h1>
            <p>${esc(S.settings.store_tagline || 'Pesan mandiri, jam pasti, dapur tertata 🌸')}${TABLE_NO ? ` · <b>📍 Meja ${esc(TABLE_NO)}</b>` : ''}</p>
          </div>
          <div class="hero-tools">
            <span class="live-pill" style="${openNow ? '' : 'background:var(--peach)'}">
              <i class="live-dot" style="${openNow ? '' : 'background:#dc2626'}"></i>${openNow ? 'Buka' : 'Tutup'}
            </span>
            <button class="icon-btn" title="Ganti Tema" data-act="toggle-theme">${document.documentElement.getAttribute('data-theme') === 'dark' ? '☀️' : '🌙'}</button>
          </div>
        </div>
        <span class="fl">🍜</span>
      </div>

      ${roleSwitcher}
      ${mainView}

      ${
        S.role === 'cust'
          ? `<div class="nav no-print">
              <div class="nav-inner">
                <button class="${S.tab === 'menu' ? 'on' : ''}" data-act="ctab" data-val="menu">🍲 Menu</button>
                <button class="${S.tab === 'orders' ? 'on' : ''}" data-act="ctab" data-val="orders">🧾 Pesanan (${S.customerOrders.length})</button>
              </div>
            </div>`
          : ''
      }

      ${renderCartBar()}
      ${renderWizardSheet()}
      ${renderLoginModal()}
      ${renderCrudModal()}
      ${renderResetPwModal()}
    `;

    renderToastOnly();

    if (activeId) {
      const nextEl = document.getElementById(activeId);
      if (nextEl && typeof nextEl.focus === 'function') {
        nextEl.focus({ preventScroll: true });
        if (selStart !== null && typeof nextEl.setSelectionRange === 'function') {
          try {
            nextEl.setSelectionRange(selStart, selEnd);
          } catch {}
        }
      }
    }
    window.scrollTo(scrollX, scrollY);
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-act]');
    if (!btn) return;
    const act = btn.dataset.act;

    switch (act) {
      case 'toggle-theme':
        toggleTheme();
        break;
      case 'role':
        switchRole(btn.dataset.val);
        break;
      case 'close-login':
        S.loginModal = null;
        S.err = '';
        render();
        break;
      case 'ctab':
        S.tab = btn.dataset.val;
        if (S.tab === 'orders') loadCustomerOrders();
        else render();
        break;
      case 'cat':
        S.menuCat = btn.dataset.val;
        render();
        break;
      case 'start-order':
        startOrder(Number(btn.dataset.id));
        break;
      case 'open-cart':
        openCartCheckout();
        break;
      case 'pick-svc':
        if (S.wizard) {
          S.wizard.svc = btn.dataset.val;
          S.err = '';
          render();
        }
        break;
      case 'pick-time':
        if (S.wizard) {
          S.wizard.time = btn.dataset.val;
          S.err = '';
          render();
        }
        break;
      case 'wiz-next':
        wizardNext();
        break;
      case 'wiz-back':
        if (S.wizard && S.wizard.step > 1) {
          S.wizard.step = S.wizard.step === 4 && !S.wizard.menu ? 2 : S.wizard.step - 1;
          S.err = '';
          render();
        }
        break;
      case 'wiz-close':
        closeWizard();
        break;
      case 'wiz-finish':
        S.wizard = null;
        S.tab = 'orders';
        loadCustomerOrders();
        break;
      case 'ad-qty':
        wizardAddonQty(Number(btn.dataset.id), Number(btn.dataset.delta));
        break;
      case 'cart-qty':
        updateCartQty(Number(btn.dataset.idx), Number(btn.dataset.delta));
        break;
      case 'add-more':
        addMoreFromWizard();
        break;
      case 'confirm-order':
        confirmOrder();
        break;
      case 'pick-pay':
        selectPaymentMethod(btn.dataset.val);
        break;
      case 'submit-pay':
        submitPayment();
        break;
      case 'resume-pay':
        resumePayment(Number(btn.dataset.id));
        break;
      case 'seen':
        markOrderSeen(Number(btn.dataset.id));
        break;
      case 'search-order':
        S.orderSearch = ($('#order-search')?.value || '').trim();
        loadCustomerOrders();
        break;
      case 'ktab':
        S.kitchenTab = btn.dataset.val;
        loadKitchenOrders();
        break;
      case 'refresh-now':
        refreshActiveRole();
        break;
      case 'kitchen-next':
        kitchenAdvance(Number(btn.dataset.id));
        break;
      case 'atab':
        S.atab = btn.dataset.val;
        S.err = '';
        refreshActiveRole();
        break;
      case 'pay-filter':
        S.payFilter = btn.dataset.val;
        loadAdminOrders();
        break;
      case 'search-admin':
        S.paySearch = ($('#pay-search')?.value || '').trim();
        loadAdminOrders();
        break;
      case 'conf-pay':
        confirmPayment(Number(btn.dataset.id), btn.dataset.dec);
        break;
      case 'tog-item':
        toggleMenuOrAddon(btn.dataset.type, Number(btn.dataset.id));
        break;
      case 'open-crud': {
        const type = btn.dataset.type;
        const mode = btn.dataset.mode === 'edit' ? 'update' : 'create';
        const list = type === 'menus' ? S.menus : S.addons;
        const found = mode === 'update' ? list.find((x) => x.id === Number(btn.dataset.id)) : null;
        openCrudModal(type, mode, found);
        break;
      }
      case 'del-item':
        deleteCrudItem(btn.dataset.type, Number(btn.dataset.id), btn.dataset.name || 'item');
        break;
      case 'pick-emoji':
        if (S.crudModal) {
          S.crudModal.item.emoji = btn.dataset.val;
          render();
        }
        break;
      case 'remove-img':
        if (S.crudModal) {
          S.crudModal.remove_image = !S.crudModal.remove_image;
          render();
        }
        break;
      case 'close-crud':
        S.crudModal = null;
        S.err = '';
        render();
        break;
      case 'toggle-rm-qris':
        S.removeQris = !S.removeQris;
        render();
        break;
      case 'open-reset-pw':
        S.err = '';
        S.resetPwModal = { id: Number(btn.dataset.id), username: btn.dataset.name || '' };
        render();
        break;
      case 'close-reset-pw':
        S.resetPwModal = null;
        S.err = '';
        render();
        break;
      case 'del-staff':
        deleteStaffUser(Number(btn.dataset.id), btn.dataset.name || '');
        break;
      case 'period':
        S.period = btn.dataset.val;
        loadReports();
        break;
      case 'apply-custom-rep':
        S.customStart = $('#rep-start')?.value || S.customStart;
        S.customEnd = $('#rep-end')?.value || S.customEnd;
        loadReports();
        break;
      case 'print-report':
        window.print();
        break;
      case 'logout':
        logout();
        break;
    }
  });

  document.addEventListener('input', (e) => {
    if (e.target.id === 'menu-search') {
      S.menuSearch = e.target.value;
      render();
    } else if (e.target.id === 'order-search') {
      S.orderSearch = e.target.value;
    } else if (e.target.id === 'pay-search') {
      S.paySearch = e.target.value;
    } else if (e.target.id === 'tm' && S.wizard) {
      S.wizard.time = e.target.value;
    } else if (e.target.id === 'cust-name' && S.wizard) {
      S.wizard.customer_name = e.target.value;
    } else if (e.target.id === 'cust-phone' && S.wizard) {
      S.wizard.customer_phone = e.target.value;
    } else if (e.target.id === 'cust-note' && S.wizard) {
      S.wizard.customer_note = e.target.value;
    }
  });

  document.addEventListener('submit', (e) => {
    if (e.target.id === 'form-login') doLogin(e);
    else if (e.target.id === 'form-crud') submitCrudModal(e);
    else if (e.target.id === 'form-settings') saveSettings(e);
    else if (e.target.id === 'form-password') changePassword(e);
    else if (e.target.id === 'form-new-staff') createStaffUser(e);
    else if (e.target.id === 'form-reset-pw') submitResetStaffPw(e);
  });

  // Boot aplikasi
  (async () => {
    if (S.role !== 'login') {
      await refreshActiveRole();
    } else {
      render();
    }
    S.bootedPoll = true;
    setInterval(() => {
      if (document.visibilityState === 'visible' && S.role !== 'login') {
        refreshActiveRole(true);
      }
    }, 5000);
  })();
})();

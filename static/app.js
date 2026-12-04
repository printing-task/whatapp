

// ====================================================================
// DASHBOARD STATE, ROLE AUTHENTICATION & WORKFLOW BOOTSTRAP
// ====================================================================
let currentBilling = null;
let isAuthenticated = false;
let currentUser = null;
let authToken = localStorage.getItem('pt_auth_token') || '';
let currentStageFilter = 'all';
let currentOrdersStageFilter = 'all';
let currentOrdersSearchQuery = '';
let currentChatBotEnabled = true;
let allOrders = [];
let ordersDesignersPool = [];
let teamUsers = [];
let activeChatOrder = null;
let _lastBillingErrorPrompt = 0;

function escSaasHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

const _nativeFetch = window.fetch.bind(window);
window.fetch = async function (input, init = {}) {
    const urlStr = typeof input === 'string' ? input : (input && input.url ? input.url : '');
    if (urlStr.includes('/api/dashboard/') && !urlStr.includes('/api/dashboard/auth/login')) {
        init = Object.assign({}, init);
        const headers = new Headers(init.headers || {});
        if (authToken && !headers.has('Authorization')) {
            headers.set('Authorization', 'Bearer ' + authToken);
        }
        init.headers = headers;
        if (!init.credentials) init.credentials = 'same-origin';
    }
    const resp = await _nativeFetch(input, init);
    if (resp.status === 401 && urlStr.includes('/api/dashboard/') && !urlStr.includes('/api/dashboard/auth/')) {
        isAuthenticated = false;
        showLoginOverlay('Session expired. Please sign in again.');
    }
    return resp;
};

function showLoginOverlay(errMsg = '') {
    const ov = document.getElementById('auth-login-overlay');
    if (ov) ov.classList.remove('hidden');
    const errBox = document.getElementById('login-error-box');
    if (errBox) {
        if (errMsg) {
            errBox.textContent = errMsg;
            errBox.classList.remove('hidden');
        } else {
            errBox.classList.add('hidden');
        }
    }
}

function hideLoginOverlay() {
    document.getElementById('auth-login-overlay')?.classList.add('hidden');
}

function fillDemoLogin(email, pass) {
    const eEl = document.getElementById('login-email');
    const pEl = document.getElementById('login-password');
    if (eEl) eEl.value = email;
    if (pEl) pEl.value = pass;
}

function updateAvailabilityBadge(userObj) {
    const btn = document.getElementById('header-avail-btn');
    if (!btn || !userObj) return;
    if (userObj.is_available) {
        btn.className = 'px-2 py-1 rounded-lg text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-300 transition whitespace-nowrap';
        btn.innerHTML = '🟢 Free';
    } else {
        btn.className = 'px-2 py-1 rounded-lg text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-300 transition whitespace-nowrap';
        btn.innerHTML = '🔴 Busy';
    }
}

function applyRoleBasedUI() {
    if (!currentUser) return;
    const role = currentUser.role || 'sales';
    const roleLabels = {
        superadmin: 'Superadmin',
        sales: 'Sales Exec',
        designer: 'Designer',
        production: 'Production',
        accounts: 'Accounts',
        dispatch: 'Dispatch'
    };

    const pill = document.getElementById('header-user-pill');
    const uName = document.getElementById('header-user-name');
    const uRole = document.getElementById('header-user-role');
    if (pill) pill.classList.remove('hidden');
    if (uName) uName.textContent = currentUser.name || currentUser.email || 'Staff';
    if (uRole) uRole.textContent = roleLabels[role] || role.toUpperCase();
    updateAvailabilityBadge(currentUser);

    document.querySelectorAll('[data-roles]').forEach(el => {
        const allowed = (el.getAttribute('data-roles') || '').split(',').map(s => s.trim());
        if (allowed.includes(role)) {
            el.classList.remove('hidden');
        } else {
            el.classList.add('hidden');
        }
    });

    const stageFilterBar = document.getElementById('inbox-stage-filter-bar');
    const stageSel = document.getElementById('inbox-stage-filter-select');
    if (stageFilterBar) {
        if (role === 'superadmin' || role === 'sales') {
            stageFilterBar.classList.remove('hidden');
        } else {
            stageFilterBar.classList.add('hidden');
            currentStageFilter = 'all';
            if (stageSel) stageSel.value = 'all';
        }
    }

    const delChatBtn = document.getElementById('menu-delete-chat-btn');
    if (delChatBtn) delChatBtn.classList.toggle('hidden', role !== 'superadmin');

    // Clear stale chat pane when switching roles/users
    if (!['chats', 'orders', 'team', 'analytics', 'templates', 'testai', 'webhooks', 'broadcast', 'calls', 'catalog'].includes(activeTab)) {
        switchTab('chats');
    } else {
        const activeBtn = document.getElementById('tab-btn-' + activeTab);
        if (activeBtn && activeBtn.classList.contains('hidden')) {
            switchTab('chats');
        }
    }
}

async function handleLoginSubmit(e) {
    e.preventDefault();
    const email = (document.getElementById('login-email')?.value || '').trim();
    const password = document.getElementById('login-password')?.value || '';
    const errBox = document.getElementById('login-error-box');
    const btn = document.getElementById('login-submit-btn');

    if (errBox) errBox.classList.add('hidden');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = `<i class="fas fa-spinner fa-spin mr-1.5"></i>Signing in...`;
    }

    try {
        const res = await _nativeFetch('/api/dashboard/auth/login', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ email, password })
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            if (errBox) {
                errBox.textContent = data.error || 'Login failed. Please check credentials.';
                errBox.classList.remove('hidden');
            }
            return;
        }
        authToken = data.token || '';
        if (authToken) localStorage.setItem('pt_auth_token', authToken);
        currentUser = data.user;
        isAuthenticated = true;
        currentPhone = null;
        activeChatOrder = null;
        hideLoginOverlay();
        applyRoleBasedUI();

        const dbBadge = document.getElementById('header-db-badge');
        if (dbBadge && data.db_driver) dbBadge.textContent = 'DB: ' + String(data.db_driver).toUpperCase();

        await fetchData(true);
        if (currentUser && (currentUser.role === 'superadmin' || currentUser.role === 'sales')) {
            fetchTeamUsers();
        }
    } catch (err) {
        if (errBox) {
            errBox.textContent = 'Network error: ' + err.message;
            errBox.classList.remove('hidden');
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = `<i class="fas fa-right-to-bracket mr-1.5"></i>Sign In to Workspace`;
        }
    }
}

async function handleLogout() {
    try { await fetch('/api/dashboard/auth/logout', { method: 'POST' }); } catch (_) {}
    authToken = '';
    localStorage.removeItem('pt_auth_token');
    currentUser = null;
    isAuthenticated = false;
    currentPhone = null;
    activeChatOrder = null;
    allConversations = [];
    document.getElementById('header-user-pill')?.classList.add('hidden');
    showLoginOverlay();
}

async function toggleMyAvailability() {
    if (!currentUser) return;
    const nextVal = !currentUser.is_available;
    try {
        const res = await fetch('/api/dashboard/auth/availability', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ is_available: nextVal })
        });
        const data = await res.json();
        if (res.ok && data.success) {
            currentUser.is_available = data.is_available;
            updateAvailabilityBadge(currentUser);
            if (Array.isArray(data.auto_assigned) && data.auto_assigned.length > 0) {
                alert(`🎉 Auto-assigned ${data.auto_assigned.length} waiting order(s) to free designer(s)!`);
                fetchData(true);
            }
        }
    } catch (err) {
        alert('Failed to update availability: ' + err.message);
    }
}

async function bootstrapAuthAndDashboard() {
    try {
        const headers = {};
        if (authToken) headers['Authorization'] = 'Bearer ' + authToken;
        const res = await _nativeFetch('/api/dashboard/auth/me', { headers, credentials: 'same-origin' });
        const data = await res.json();
        const dbBadge = document.getElementById('header-db-badge');
        if (dbBadge && data.db_driver) dbBadge.textContent = 'DB: ' + String(data.db_driver).toUpperCase();

        if (data.authenticated && data.user) {
            currentUser = data.user;
            isAuthenticated = true;
            hideLoginOverlay();
            applyRoleBasedUI();
            await fetchData(true);
            if (currentUser.role === 'superadmin' || currentUser.role === 'sales') {
                fetchTeamUsers();
            }
        } else {
            isAuthenticated = false;
            showLoginOverlay();
        }
    } catch (err) {
        isAuthenticated = false;
        showLoginOverlay();
    }
}

async function refreshBillingUI(billingObj = null) {
    // Billing endpoint disabled for standalone Hostinger deployment
    if (!billingObj) return;
    let b = billingObj;
    currentBilling = b;

    const coins = Math.floor(Number((b.wallet && b.wallet.balance) || 0));
    const hc = document.getElementById('header-wallet-coins');
    const mc = document.getElementById('mnav-wallet-coins');
    const pt = document.getElementById('header-plan-tag');
    if (hc) hc.textContent = String(coins);
    if (mc) mc.textContent = String(coins);
    if (pt) {
        pt.textContent = b.is_admin ? 'ADMIN' : (b.plan && b.plan.active ? String(b.plan.tier).toUpperCase() : 'PAYG');
    }

    const banner = document.getElementById('demo-onboarding-banner');
    const demoCountEl = document.getElementById('demo-remaining-count');
    if (demoCountEl) demoCountEl.textContent = String(b.demo_remaining ?? 0);
    if (banner) {
        if (b.needs_meta_setup && !b.is_admin) {
            banner.classList.remove('hidden');
        } else {
            banner.classList.add('hidden');
        }
    }

    const modal = document.getElementById('billing-modal');
    if (modal && !modal.classList.contains('hidden')) {
        renderBillingModal(b);
    }
}

function renderBillingModal(b) {
    if (!b) return;
    const coins = Math.floor(Number((b.wallet && b.wallet.balance) || 0));
    const balEl = document.getElementById('billing-modal-balance');
    if (balEl) balEl.textContent = `${coins} Coins (₹${coins})`;

    const titleEl = document.getElementById('billing-summary-title');
    const subEl = document.getElementById('billing-summary-subtitle');
    const mode = b.billing_mode === 'byo_meta' ? 'byo_meta' : 'managed_meta';

    if (titleEl) {
        if (b.is_admin) {
            titleEl.textContent = 'Platform Owner Workspace (Admin)';
        } else if (b.plan && b.plan.active) {
            titleEl.textContent = `Active Plan: ${String(b.plan.tier).toUpperCase()} — ${b.plan.remaining}/${b.plan.quota} 24h convs left`;
        } else {
            titleEl.textContent = `Pay-As-You-Go (${mode === 'byo_meta' ? 'Own Meta ₹1/conv' : 'Managed Meta ₹2/conv'})`;
        }
    }
    if (subEl) {
        const metaNote = b.has_own_meta
            ? 'Own Meta Credentials Connected (50% Half-Price Rates Unlocked)'
            : `Free Demos left: ${b.demo_remaining ?? 0}/${b.demo_limit ?? 3} (No Meta setup needed to test)`;
        subEl.textContent = metaNote;
    }

    const cardManaged = document.getElementById('mode-card-managed');
    const cardByo = document.getElementById('mode-card-byo');
    if (cardManaged) {
        cardManaged.className = mode === 'managed_meta'
            ? 'text-left p-3.5 rounded-2xl border-2 border-emerald-500 bg-emerald-50/70 transition space-y-1'
            : 'text-left p-3.5 rounded-2xl border-2 border-slate-200 bg-white hover:border-emerald-300 transition space-y-1';
    }
    if (cardByo) {
        cardByo.className = mode === 'byo_meta'
            ? 'text-left p-3.5 rounded-2xl border-2 border-indigo-500 bg-indigo-50/70 transition space-y-1'
            : 'text-left p-3.5 rounded-2xl border-2 border-slate-200 bg-white hover:border-indigo-300 transition space-y-1';
    }

    const grid = document.getElementById('billing-plans-grid');
    if (grid) {
        const catalog = b.plans_catalog || {
            starter: { name: 'Starter', conversations: 600, managed_meta_price: 999, byo_meta_price: 499 },
            growth: { name: 'Growth', conversations: 2000, managed_meta_price: 2499, byo_meta_price: 1199 },
            pro: { name: 'Pro Scale', conversations: 5000, managed_meta_price: 4999, byo_meta_price: 2499 }
        };
        const activeTier = b.plan && b.plan.active ? b.plan.tier : '';
        grid.innerHTML = ['starter', 'growth', 'pro'].map(pid => {
            const p = catalog[pid];
            const price = mode === 'byo_meta' ? p.byo_meta_price : p.managed_meta_price;
            const strike = mode === 'byo_meta' ? `<span class="line-through text-slate-400 text-[11px] mr-1">₹${p.managed_meta_price}</span>` : '';
            const isPopular = pid === 'growth';
            const isCurrent = activeTier === pid;
            return `
                <div class="p-3.5 rounded-2xl border ${isPopular ? 'border-emerald-400 bg-emerald-50/40 shadow-sm' : 'border-slate-200 bg-slate-50/60'} flex flex-col justify-between space-y-3">
                    <div>
                        <div class="flex items-center justify-between gap-1">
                            <span class="font-extrabold text-slate-900 text-sm">${escSaasHtml(p.name)}</span>
                            ${isPopular ? '<span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full bg-emerald-600 text-white">Popular</span>' : ''}
                        </div>
                        <div class="mt-1.5 flex items-baseline gap-1">
                            ${strike}
                            <span class="text-xl font-extrabold text-slate-900">₹${price}</span>
                            <span class="text-[11px] text-slate-500">/ month</span>
                        </div>
                        <p class="text-[11px] text-slate-600 font-semibold mt-1">${Number(p.conversations).toLocaleString()} conversations (24h)</p>
                    </div>
                    <button type="button" onclick="subscribePlan('${pid}')"
                            class="w-full py-2 rounded-xl font-bold text-xs transition ${isCurrent ? 'bg-slate-800 text-white' : (mode === 'byo_meta' ? 'bg-indigo-600 hover:bg-indigo-700 text-white' : 'bg-emerald-600 hover:bg-emerald-700 text-white')}">
                        ${isCurrent ? 'Current Plan (Renew)' : `Activate (${price} Coins)`}
                    </button>
                </div>
            `;
        }).join('');
    }
    calcBillingPreview();
}

function openBillingModal() {}
function closeBillingModal() {}

function closeBillingModal() {
    const modal = document.getElementById('billing-modal');
    if (modal) modal.classList.add('hidden');
}

function calcBillingPreview() {
    const countEl = document.getElementById('billing-calc-count');
    const resEl = document.getElementById('billing-calc-result');
    const noteEl = document.getElementById('billing-calc-mode-note');
    const count = Math.max(1, parseInt(countEl?.value || '200', 10) || 200);
    const mode = currentBilling && currentBilling.billing_mode === 'byo_meta' ? 'byo_meta' : 'managed_meta';
    const rate = mode === 'byo_meta' ? 1 : 2;
    const total = count * rate;
    if (resEl) resEl.textContent = `${total.toLocaleString()} Coins (₹${total.toLocaleString()})`;
    if (noteEl) noteEl.textContent = mode === 'byo_meta' ? 'Own Meta @ ₹1/conv (Infra only)' : 'Managed Meta @ ₹2/conv';
}

async function setBillingMode(mode) {
    try {
        const res = await fetch('/api/billing/mode', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ billing_mode: mode })
        });
        const data = await res.json();
        if (res.ok && data.billing) {
            currentBilling = data.billing;
            renderBillingModal(currentBilling);
            refreshBillingUI(currentBilling);
        }
    } catch (err) {
        alert('Unable to switch mode: ' + err.message);
    }
}

async function subscribePlan(planId) {
    const mode = (currentBilling && currentBilling.billing_mode) || 'managed_meta';
    const catalog = (currentBilling && currentBilling.plans_catalog) || {};
    const p = catalog[planId] || { name: planId, managed_meta_price: 999, byo_meta_price: 499 };
    const price = mode === 'byo_meta' ? p.byo_meta_price : p.managed_meta_price;
    if (!confirm(`Activate ${p.name} monthly plan for ${price} Growhaz Wallet Coins (₹${price})?`)) return;

    try {
        const res = await fetch('/api/billing/subscribe', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ plan_id: planId, billing_mode: mode })
        });
        const data = await res.json();
        if (res.ok && data.success) {
            alert(data.message || 'Plan activated!');
            currentBilling = data.billing;
            renderBillingModal(currentBilling);
            refreshBillingUI(currentBilling);
        } else if (res.status !== 402) {
            alert(data.detail || data.message || 'Plan activation failed.');
        }
    } catch (err) {
        alert('Error activating plan: ' + err.message);
    }
}

async function confirmWithBillingEstimate(phones, fallbackPrompt) {
    return confirm(fallbackPrompt);
}

async function refreshGraphAndSecurityPanels() {
    if (!isAuthenticated) return;
    try {
        const [gRes, sRes] = await Promise.all([
            fetch('/api/dashboard/graph/status'),
            fetch('/api/dashboard/security-events')
        ]);
        if (gRes.ok) {
            const gData = await gRes.json();
            const neo = gData.neo4j || {};
            const pill = document.getElementById('neo4j-status-pill');
            if (pill) {
                if (neo.connected) {
                    pill.textContent = neo.provider === 'supabase' ? 'Supabase Cloud Live' : 'Neo4j Aura Live';
                    pill.className = 'px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold';
                    pill.title = neo.uri_host ? `Connected to ${neo.uri_host}` : 'Cloud database connected';
                } else {
                    pill.textContent = neo.mode || 'Local Fallback';
                    pill.className = 'px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-extrabold';
                    pill.title = neo.error || 'Using local SQLite fallback';
                }
            }
            const nc = document.getElementById('neo4j-node-count');
            const ec = document.getElementById('neo4j-edge-count');
            const mc = document.getElementById('neo4j-msg-count');
            if (nc) nc.textContent = String(neo.node_count ?? 0);
            if (ec) ec.textContent = String(neo.relationship_count ?? 0);
            if (mc) mc.textContent = String(neo.message_nodes ?? 0);
        }
        if (sRes.ok) {
            const sData = await sRes.json();
            const modelLbl = document.getElementById('guard-model-label');
            const cntEl = document.getElementById('stat-blocked-attacks');
            const listEl = document.getElementById('guard-events-list');
            const events = sData.events || [];
            if (modelLbl && sData.guard_model) modelLbl.textContent = sData.guard_model;
            if (cntEl) cntEl.textContent = String(events.length);
            if (listEl) {
                if (events.length === 0) {
                    listEl.innerHTML = '<span class="text-slate-400 italic">No prompt-injection attempts recorded yet.</span>';
                } else {
                    listEl.innerHTML = events.slice(0, 10).map(ev => `
                        <div class="p-2 rounded-lg bg-rose-50/60 border border-rose-100 flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-bold text-rose-800 truncate">${escSaasHtml(ev.reason || ev.detector || 'Blocked Prompt')}</div>
                                <div class="text-[10px] text-slate-600 truncate">${escSaasHtml((ev.message_preview || '').slice(0, 120))}</div>
                            </div>
                            <span class="text-[9px] font-mono text-rose-600 flex-shrink-0">${escSaasHtml(ev.detector || 'Guard')}</span>
                        </div>
                    `).join('');
                }
            }
        }
    } catch (_) {}
}

async function queryNeo4jGraph() {
    const q = (document.getElementById('neo4j-search-input')?.value || '').trim();
    const box = document.getElementById('neo4j-query-results');
    if (box) box.innerHTML = '<span class="text-purple-600"><i class="fas fa-spinner fa-spin mr-1"></i> Querying Supabase Cloud DB...</span>';
    try {
        const res = await fetch('/api/dashboard/graph/query', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ query: q })
        });
        const data = await res.json();
        const edges = (data.neo4j && data.neo4j.edges) || [];
        const dna = data.dna_matches || [];
        if (box) {
            if (edges.length === 0 && dna.length === 0) {
                box.innerHTML = '<span class="text-slate-400 italic">No matching Knowledge Graph edges or DNA facts found.</span>';
                return;
            }
            const edgeHtml = edges.map(e => `
                <div class="flex items-center gap-1.5 text-[11px] py-0.5">
                    <span class="font-bold text-slate-800">${escSaasHtml(e.source)}</span>
                    <span class="px-1.5 py-0.2 rounded bg-purple-100 text-purple-800 font-mono text-[10px]">${escSaasHtml(e.relation)}</span>
                    <span class="font-semibold text-indigo-700">${escSaasHtml(e.target)}</span>
                </div>
            `).join('');
            const dnaHtml = dna.slice(0, 4).map(d => `
                <div class="text-[10px] text-emerald-700 font-medium py-0.5">🧬 ${escSaasHtml(typeof d === 'string' ? d : (d.text || d.name || JSON.stringify(d)))}</div>
            `).join('');
            box.innerHTML = edgeHtml + dnaHtml;
        }
    } catch (err) {
        if (box) box.innerHTML = `<span class="text-rose-600">Error querying graph: ${escSaasHtml(err.message)}</span>`;
    }
}

async function testPromptGuardFromDashboard() {
    const inputEl = document.getElementById('guard-test-input');
    const btnEl = document.getElementById('guard-test-btn');
    const resEl = document.getElementById('guard-test-result');
    const text = (inputEl?.value || '').trim();
    if (!text) return;
    if (btnEl) {
        btnEl.disabled = true;
        btnEl.textContent = 'Scanning...';
    }
    try {
        const res = await fetch('/api/dashboard/test-guard', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ text })
        });
        const data = await res.json();
        if (resEl) {
            resEl.classList.remove('hidden');
            if (data.blocked) {
                resEl.className = 'p-2.5 rounded-xl text-[11px] font-bold bg-rose-100 border border-rose-200 text-rose-800';
                resEl.textContent = `🛡️ BLOCKED (${data.detector}, ${Math.round(data.latency_ms || 0)}ms): ${data.reason || 'Unsafe prompt injection'}`;
            } else {
                resEl.className = 'p-2.5 rounded-xl text-[11px] font-bold bg-emerald-100 border border-emerald-200 text-emerald-800';
                resEl.textContent = `✅ SAFE (${data.detector}, ${Math.round(data.latency_ms || 0)}ms): Allowed to reach AI engine.`;
            }
        }
        refreshGraphAndSecurityPanels();
    } catch (err) {
        if (resEl) {
            resEl.classList.remove('hidden');
            resEl.className = 'p-2.5 rounded-xl text-[11px] font-bold bg-rose-100 text-rose-800';
            resEl.textContent = 'Scan error: ' + err.message;
        }
    } finally {
        if (btnEl) {
            btnEl.disabled = false;
            btnEl.textContent = 'Scan Input';
        }
    }
}

async function openCustomerGraphModal() {
    if (typeof closeChatActionsMenu === 'function') closeChatActionsMenu();
    if (!currentPhone) {
        alert('Select a customer chat first to inspect their Customer Knowledge Graph.');
        return;
    }
    const modal = document.getElementById('graph-modal');
    if (modal) modal.classList.remove('hidden');
    const profileBox = document.getElementById('graph-modal-profile');
    const nodesBox = document.getElementById('graph-modal-nodes');
    const edgesBox = document.getElementById('graph-modal-edges');
    const epBox = document.getElementById('graph-modal-episodes');
    const titleEl = document.getElementById('graph-modal-title');
    if (titleEl) titleEl.textContent = `Knowledge Graph • ${currentPhone}`;
    if (profileBox) profileBox.textContent = 'Fetching Supabase Cloud subgraph...';

    try {
        const res = await fetch(`/api/dashboard/graph/customer/${encodeURIComponent(currentPhone)}`);
        const data = await res.json();
        const prof = data.profile || {};
        const graph = data.graph || {};
        if (profileBox) {
            const parts = [
                prof.contact_name ? `Name: ${prof.contact_name}` : null,
                prof.business_name ? `Business: ${prof.business_name}` : null,
                prof.business_type ? `Category: ${prof.business_type}` : null,
                prof.locality ? `Area: ${prof.locality}` : null,
                prof.existing_ecosystem ? `Tools: ${prof.existing_ecosystem}` : null
            ].filter(Boolean);
            profileBox.textContent = parts.length > 0 ? parts.join('  •  ') : 'No structured profile extracted yet. Chat naturally with this customer to build their Knowledge Graph.';
        }
        const nodes = graph.nodes || [];
        const edges = graph.edges || [];
        const episodes = graph.episodes || [];
        if (nodesBox) {
            nodesBox.innerHTML = nodes.length === 0
                ? '<span class="text-slate-400 italic">No graph entity nodes yet.</span>'
                : nodes.map(n => `<div class="p-1.5 rounded-lg bg-white border border-slate-200 flex items-center justify-between gap-2"><span class="font-bold text-slate-800 truncate">${escSaasHtml(n.name || n.id)}</span><span class="px-1.5 py-0.5 rounded bg-teal-100 text-teal-800 text-[10px] font-mono">${escSaasHtml(n.label || 'Entity')}</span></div>`).join('');
        }
        if (edgesBox) {
            edgesBox.innerHTML = edges.length === 0
                ? '<span class="text-slate-400 italic">No graph relationships yet.</span>'
                : edges.map(e => `<div class="p-1.5 rounded-lg bg-white border border-slate-200 text-[11px]"><span class="font-bold">${escSaasHtml(e.source)}</span> <span class="text-indigo-600 font-mono text-[10px]">[${escSaasHtml(e.relation)}]</span> <span class="font-semibold">${escSaasHtml(e.target)}</span></div>`).join('');
        }
        if (epBox) {
            epBox.innerHTML = episodes.length === 0
                ? '<span class="text-slate-400 italic">No episodes logged yet.</span>'
                : episodes.map(ep => {
                    const txt = typeof ep === 'string'
                        ? ep
                        : `${ep.content || ''}${ep.timestamp ? ' (' + String(ep.timestamp).slice(0, 16).replace('T', ' ') + ')' : ''}`;
                    return `<div class="p-1.5 rounded-lg bg-white border border-slate-200 text-[11px] text-slate-700">${escSaasHtml(txt)}</div>`;
                }).join('');
        }
    } catch (err) {
        if (profileBox) profileBox.textContent = 'Error loading Knowledge Graph: ' + err.message;
    }
}

function closeGraphModal() {
    const modal = document.getElementById('graph-modal');
    if (modal) modal.classList.add('hidden');
}

// ====================================================================
// MOBILE RESPONSIVENESS HELPERS
// ====================================================================
let mobileActivePane = 'list';
let lastViewportIsDesktop = window.innerWidth >= 768;

function showMobileChat() {
    mobileActivePane = 'chat';
    if (window.innerWidth < 768) {
        const paneList = document.getElementById('pane-conversations');
        const paneChat = document.getElementById('pane-chat');
        if (paneList) {
            paneList.classList.add('hidden');
            paneList.classList.remove('flex');
        }
        if (paneChat) {
            paneChat.classList.remove('hidden');
            paneChat.classList.add('flex');
        }
    }
}

function showMobileList() {
    mobileActivePane = 'list';
    if (window.innerWidth < 768) {
        const paneList = document.getElementById('pane-conversations');
        const paneChat = document.getElementById('pane-chat');
        if (paneList) {
            paneList.classList.remove('hidden');
            paneList.classList.add('flex');
        }
        if (paneChat) {
            paneChat.classList.add('hidden');
            paneChat.classList.remove('flex');
        }
    }
}

window.addEventListener('resize', () => {
    const isDesktop = window.innerWidth >= 768;
    if (isDesktop === lastViewportIsDesktop) {
        // Ignore vertical resizes on mobile caused by virtual keyboard opening/closing
        return;
    }
    lastViewportIsDesktop = isDesktop;

    const paneList = document.getElementById('pane-conversations');
    const paneChat = document.getElementById('pane-chat');
    if (isDesktop) {
        if (paneList) {
            paneList.classList.remove('hidden');
            paneList.classList.add('flex');
        }
        if (paneChat) {
            paneChat.classList.remove('hidden');
            paneChat.classList.add('flex');
        }
    } else {
        if (mobileActivePane === 'chat' && currentPhone) {
            if (paneList) { paneList.classList.add('hidden'); paneList.classList.remove('flex'); }
            if (paneChat) { paneChat.classList.remove('hidden'); paneChat.classList.add('flex'); }
        } else {
            mobileActivePane = 'list';
            if (paneList) { paneList.classList.remove('hidden'); paneList.classList.add('flex'); }
            if (paneChat) { paneChat.classList.add('hidden'); paneChat.classList.remove('flex'); }
        }
    }
});

// ====================================================================
// CHAT HEADER ACTION DROPDOWN MENU HELPERS (MOBILE & COMPACT VIEW)
// ====================================================================
function toggleChatActionsMenu(e) {
    if (e) {
        e.preventDefault();
        e.stopPropagation();
    }
    const dropdown = document.getElementById('chat-actions-dropdown');
    if (dropdown) {
        dropdown.classList.toggle('hidden');
    }
}

function closeChatActionsMenu() {
    const dropdown = document.getElementById('chat-actions-dropdown');
    if (dropdown) {
        dropdown.classList.add('hidden');
    }
}

// Close dropdown on outside click
document.addEventListener('click', (e) => {
    const wrapper = document.getElementById('chat-menu-wrapper');
    if (wrapper && !wrapper.contains(e.target)) {
        closeChatActionsMenu();
    }
});

function triggerAiReplyFromMenu() {
    closeChatActionsMenu();
    triggerAiReplyForCurrent();
}

function toggleSelectModeFromMenu() {
    closeChatActionsMenu();
    toggleSelectMode(true);
}

function openBookingFromMenu() {
    closeChatActionsMenu();
    openBookCurrentContactModal();
}

function deleteChatFromMenu() {
    closeChatActionsMenu();
    deleteCurrentChat();
}

        let currentPhone = null;
        let currentContactName = 'Customer';
        let allConversations = [];
        let allTemplates = [];
        let allLeads = [];
        let localTypingPhone = null;
        let activeTab = 'chats';

        const whFullUrlEl = document.getElementById('webhook-full-url');
        if (whFullUrlEl) whFullUrlEl.innerText = window.location.origin + '/api/webhook';

        function switchTab(tab) {
            activeTab = tab;
            ['chats', 'orders', 'team', 'analytics', 'testai', 'templates', 'bookings', 'webhooks', 'broadcast', 'calls', 'catalog'].forEach(t => {
                const view = document.getElementById('view-' + t);
                const btn = document.getElementById('tab-btn-' + t);
                if (view) {
                    if (t === tab) {
                        view.classList.remove('hidden');
                        view.scrollTop = 0;
                    } else {
                        view.classList.add('hidden');
                    }
                }
                if (btn) {
                    if (t === tab) {
                        btn.className = 'px-3 py-2 rounded-lg bg-white text-emerald-700 font-bold shadow-sm transition flex items-center space-x-1.5 flex-shrink-0';
                    } else {
                        btn.className = 'px-3 py-2 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-white/60 transition flex items-center space-x-1.5 flex-shrink-0';
                    }
                }
            });

            if (tab === 'orders') fetchOrders();
            if (tab === 'team') fetchTeamUsers();
            if (tab === 'analytics') refreshGraphAndSecurityPanels();
            if (tab === 'templates') { fetchTemplates(); fetchMetaTemplates(); }
            if (tab === 'bookings') fetchBookings();
            if (tab === 'webhooks') fetchWebhooks();
            if (tab === 'calls') { fetchCallLogs(); checkCallingApiStatus(); }
            if (tab === 'catalog') { fetchMetaCatalog(); }
            if (tab === 'broadcast') {
                if (typeof initCampaignDefaults === 'function') initCampaignDefaults();
                populateBroadcastTemplateDropdown();
                populateBroadcastMetaTemplates();
                loadLeadsTable();
                updateBroadcastContactsCount();
            }
        }

        async function fetchData(manual = false) {
            const refreshIcon = document.getElementById('refresh-icon');
            if (!isAuthenticated) {
                if (refreshIcon) refreshIcon.classList.remove('fa-spin');
                return;
            }
            if (manual && refreshIcon) refreshIcon.classList.add('fa-spin');
            if (manual && typeof refreshBillingUI === 'function') refreshBillingUI();

            try {
                // Fetch stats and conversations in PARALLEL for ultra-fast loading
                const [statsRes, convsRes] = await Promise.all([
                    fetch('/api/dashboard/stats'),
                    fetch('/api/dashboard/conversations')
                ]);

                if (statsRes && statsRes.ok) {
                    const stats = await statsRes.json();
                    const totalMsg = stats.total_messages || 0;
                    const inMsg = stats.inbound_messages || 0;
                    const outMsg = stats.outbound_messages || 0;

                    const totalEl = document.getElementById('stat-total-messages');
                    const inEl = document.getElementById('stat-inbound');
                    const outEl = document.getElementById('stat-outbound');
                    const contactsEl = document.getElementById('stat-contacts');
                    const bookingsEl = document.getElementById('stat-bookings');
                    const navBookingsEl = document.getElementById('nav-bookings-count');
                    const engineEl = document.getElementById('stat-engine-badge');

                    if (totalEl) totalEl.innerText = totalMsg;
                    if (inEl) inEl.innerText = inMsg;
                    if (outEl) outEl.innerText = outMsg;
                    if (contactsEl) contactsEl.innerText = stats.total_contacts || 0;
                    if (bookingsEl) bookingsEl.innerText = stats.total_bookings || 0;
                    if (navBookingsEl) navBookingsEl.innerText = stats.total_bookings || 0;
                    if (engineEl) engineEl.innerText = stats.deepseek_configured ? stats.deepseek_model : (stats.groq_configured ? stats.groq_model : 'printingtask AI');
                    const dbBadge = document.getElementById('header-db-badge');
                    if (dbBadge && stats.active_db_driver) dbBadge.textContent = 'DB: ' + String(stats.active_db_driver).toUpperCase();

                    // Update traffic balance ratio bar
                    if (totalMsg > 0) {
                        const inPct = Math.round((inMsg / totalMsg) * 100);
                        const outPct = 100 - inPct;
                        const barIn = document.getElementById('stat-bar-inbound');
                        const barOut = document.getElementById('stat-bar-outbound');
                        const pctIn = document.getElementById('stat-pct-inbound');
                        const pctOut = document.getElementById('stat-pct-outbound');
                        if (barIn) barIn.style.width = inPct + '%';
                        if (barOut) barOut.style.width = outPct + '%';
                        if (pctIn) pctIn.innerText = inPct + '%';
                        if (pctOut) pctOut.innerText = outPct + '%';
                    }
                }

                if (convsRes && convsRes.ok) {
                    const data = await convsRes.json();
                    allConversations = data.conversations || [];
                    document.getElementById('chat-count').innerText = allConversations.length;

                    // Update 24-Hour Free Promotional Window Badges & Counts
                    const freeCount = allConversations.filter(c => c.free_window_active === true).length;
                    const freeBadge = document.getElementById('badge-free-window-count');
                    const allBadge = document.getElementById('badge-all-chats-count');
                    const bannerCount = document.getElementById('free-promo-banner-count');
                    if (freeBadge) freeBadge.innerText = freeCount;
                    if (allBadge) allBadge.innerText = `(${allConversations.length})`;
                    if (bannerCount) bannerCount.innerText = freeCount;
                    if (typeof updateBroadcastContactsCount === 'function') updateBroadcastContactsCount();

                    updateStageFilterCounts();
                    filterConversations();

                    // Update active conversation free window UI & auto-deselect if chat moved out of role stage
                    if (currentPhone) {
                        const activeConv = allConversations.find(c => c.phone_number === currentPhone);
                        if (!activeConv) {
                            currentPhone = null;
                            activeChatOrder = null;
                            renderChatOrderWorkflowBar(null);
                            updateActiveFreeWindowUI(null);
                            updateBotStatusPill(true);
                            const msgBox = document.getElementById('messages-container');
                            if (msgBox) msgBox.innerHTML = `<div class="h-full flex items-center justify-center text-slate-400 text-xs p-6 text-center">Select a visible chat from your inbox.</div>`;
                        } else {
                            updateActiveFreeWindowUI(activeConv);
                            const convBotActive = activeConv.bot_enabled !== 0 && activeConv.bot_enabled !== false;
                            updateBotStatusPill(convBotActive);
                        }
                    }

                    // On desktop, auto-select first conversation. On mobile, let user see inbox first.
                    if (!currentPhone && allConversations.length > 0 && window.innerWidth >= 768) {
                        selectChat(allConversations[0].phone_number, allConversations[0].sender_name, allConversations[0].last_channel);
                    } else if (currentPhone) {
                        await loadMessages(false);
                    }
                }

                if (activeTab === 'orders') fetchOrders();
                if (activeTab === 'team') fetchTeamUsers();

                // Templates rarely change: fetch only once on boot or manual refresh
                if (allTemplates.length === 0 || manual) {
                    await fetchTemplates();
                }

                if (activeTab === 'bookings') fetchBookings();
                if (activeTab === 'webhooks') fetchWebhooks();

            } catch (err) {
                console.error("Fetch error:", err);
            } finally {
                if (manual) setTimeout(() => refreshIcon.classList.remove('fa-spin'), 400);
            }
        }

        function renderConversations(list) {
            const container = document.getElementById('conversations-container');
            if (!list || list.length === 0) {
                container.innerHTML = `
                    <div class="p-8 text-center text-slate-400 text-xs">
                        <i class="far fa-comments text-2xl mb-2 text-slate-300 block"></i>
                        No conversations yet.<br/>
                        <button onclick="openAddCustomerModal()" class="mt-2 text-emerald-600 font-bold hover:underline">+ Add New Customer</button>
                    </div>
                `;
                return;
            }

            container.innerHTML = list.map(c => {
                const isActive = c.phone_number === currentPhone;
                const activeClass = isActive ? 'bg-emerald-50/80 border-l-4 border-emerald-600' : 'hover:bg-slate-100/70';
                const isOutbound = c.last_direction === 'outbound' || c.last_message_direction === 'outbound';
                const dirIcon = isOutbound ? '<i class="fas fa-check-double text-emerald-600 mr-1 text-[10px]"></i>' : '';
                const avatarBg = getAvatarColor(c.phone_number);
                const isBotActive = c.bot_enabled !== 0 && c.bot_enabled !== false;
                const botBadge = isBotActive
                    ? '<span class="text-[9px] bg-emerald-100 text-emerald-700 font-bold px-1.5 py-0.2 rounded" title="AI Bot is auto-replying">AI</span>'
                    : '<span class="text-[9px] bg-amber-100 text-amber-800 font-bold px-1.5 py-0.2 rounded" title="Human Agent (AI paused)">Agent</span>';

                const realName = pickRealDisplayName(c.sender_name, c.phone_number);
                const displayName = realName || (c.phone_number ? (c.phone_number.startsWith('+') ? c.phone_number : `+${c.phone_number}`) : 'Customer');
                const safeTime = formatTime(c.last_time || c.last_message_time || '');
                const safeChannel = (c.last_channel && c.last_channel !== 'undefined' && c.last_channel !== 'null') ? c.last_channel : (c.channel || 'whatsapp');
                const totalMsgs = c.total_messages !== undefined ? c.total_messages : 1;
                const isFreeActive = !!(c.free_window_active || c.is_free_window_active);
                const freeSeconds = c.free_window_remaining_seconds || c.free_window_seconds_left || 0;
                const isSuperadmin = currentUser && currentUser.role === 'superadmin';
                const pTag = c.process_tag || null;
                const stageBadgeHtml = pTag ? `
                    <span class="inline-flex items-center space-x-1 px-1.5 py-0.5 rounded-full text-[9px] font-extrabold border ${pTag.badge_class || 'bg-slate-100 text-slate-700 border-slate-300'}" title="Stage: ${escapeHtml(pTag.stage_label || '')}">
                        <i class="fas ${pTag.icon || 'fa-tag'} text-[8px]"></i>
                        <span>${escapeHtml(pTag.short_label || 'Lead')}</span>
                        ${pTag.order_code ? `<span class="opacity-75 font-mono">#${escapeHtml(pTag.order_code)}</span>` : ''}
                    </span>
                    ${pTag.assigned_to_name ? `<span class="text-[9px] font-semibold text-slate-500 truncate max-w-[110px]"><i class="fas fa-user text-[8px] mr-0.5"></i>${escapeHtml(pTag.assigned_to_name)}</span>` : ''}
                ` : '';

                return `
                    <div onclick="selectChat('${c.phone_number}', '${escapeHtml(displayName)}', '${safeChannel}')" 
                         class="group p-3.5 cursor-pointer transition flex items-center space-x-3 ${activeClass}">
                        <div class="w-10 h-10 rounded-full ${avatarBg} flex items-center justify-center text-white font-bold text-xs flex-shrink-0 shadow-sm">
                            ${getInitials(displayName)}
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center space-x-1.5 truncate">
                                    <h4 class="text-xs font-bold text-slate-900 truncate">${escapeHtml(displayName)}</h4>
                                    ${botBadge}
                                </div>
                                <span class="text-[10px] text-slate-400 font-mono">${safeTime}</span>
                            </div>
                            <div class="flex items-center justify-between mt-0.5 gap-2">
                                <p class="text-xs text-slate-500 truncate flex-1 min-w-0 pr-1">
                                    ${c.is_typing
                                        ? '<span class="text-emerald-600 font-bold italic"><i class="fas fa-ellipsis fa-fade mr-1"></i>typing...</span>'
                                        : `${dirIcon}${escapeHtml(c.last_message || '')}`}
                                </p>
                                <div class="flex items-center space-x-1 flex-shrink-0">
                                    <span class="text-[10px] px-1.5 py-0.2 rounded-full bg-slate-200/80 text-slate-600 font-mono font-bold">${totalMsgs}</span>
                                    ${isSuperadmin ? `
                                        <button onclick="event.stopPropagation(); deleteChatByPhone('${c.phone_number}', '${escapeHtml(displayName)}')" title="Delete conversation" class="opacity-70 md:opacity-0 md:group-hover:opacity-100 hover:text-red-600 p-1 rounded hover:bg-red-50 text-slate-400 transition ml-1">
                                            <i class="fas fa-trash text-[11px]"></i>
                                        </button>
                                    ` : ''}
                                </div>
                            </div>
                            ${stageBadgeHtml ? `<div class="mt-1.5 flex flex-wrap items-center gap-1">${stageBadgeHtml}</div>` : ''}
                            <!-- 24-Hour Free Promotional Window Tracker Badge -->
                            <div class="mt-1.5 flex flex-wrap items-center justify-between gap-1 text-[10px]">
                                ${isFreeActive ? `
                                    <span class="inline-flex items-center space-x-1 px-1.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-extrabold border border-emerald-300">
                                        <span>🟢 Free Window (${formatFreeWindowCountdown(freeSeconds)})</span>
                                    </span>
                                    <span class="text-[9px] font-extrabold text-emerald-600 uppercase tracking-wider">₹0 Free Promo</span>
                                ` : `
                                    <span class="inline-flex items-center space-x-1 px-1.5 py-0.2 rounded-full bg-slate-100 text-slate-400 font-semibold border border-slate-200">
                                        <span>🔴 Window Expired</span>
                                    </span>
                                `}
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        }

        async function selectChat(phone, name, channel) {
            currentPhone = phone;
            const realName = pickRealDisplayName(name, phone);
            currentContactName = realName || (phone ? (phone.startsWith('+') ? phone : `+${phone}`) : 'Customer');
            toggleSelectMode(false);
            document.getElementById('active-name').innerText = currentContactName;
            document.getElementById('active-phone').innerText = phone;
            document.getElementById('active-avatar').innerHTML = getInitials(currentContactName);
            document.getElementById('active-avatar').className = `w-9 h-9 md:w-10 md:h-10 rounded-full ${getAvatarColor(phone)} flex items-center justify-center text-white font-bold shadow-sm text-xs md:text-sm flex-shrink-0`;
            
            const badge = document.getElementById('active-channel-badge');
            badge.classList.remove('hidden');
            const safeChannel = (channel && channel !== 'undefined' && channel !== 'null') ? channel : 'WHATSAPP';
            badge.innerText = safeChannel.toUpperCase().replace('_', ' ');

            // Update 24-Hour Free Window, AI Bot Pill & Active Order Template Preview immediately
            const activeConv = (allConversations || []).find(c => c.phone_number === phone);
            activeChatOrder = (activeConv && activeConv.active_order) ? activeConv.active_order : null;
            const convBotActive = activeConv ? (activeConv.bot_enabled !== 0 && activeConv.bot_enabled !== false) : true;
            updateBotStatusPill(convBotActive);
            updateActiveFreeWindowUI(activeConv);
            renderChatOrderWorkflowBar(activeChatOrder);
            renderTemplatePicker();

            const menuBtn = document.getElementById('chat-actions-menu-btn');
            if (menuBtn) menuBtn.classList.remove('hidden');

            filterConversations();
            showMobileChat();
            
            // Show instant loading feedback in messages pane
            const msgBox = document.getElementById('messages-container');
            if (msgBox && msgBox.children.length === 0) {
                msgBox.innerHTML = `
                    <div class="h-full flex flex-col items-center justify-center text-center p-6 text-slate-400">
                        <i class="fas fa-circle-notch fa-spin text-2xl text-emerald-500 mb-2"></i>
                        <p class="text-xs">Loading conversation...</p>
                    </div>
                `;
            }
            await loadMessages(true);
        }

        function updateActiveCustomerProfileUI(profile, isTyping) {
            const typingBadge = document.getElementById('active-typing-badge');
            if (typingBadge) {
                typingBadge.classList.toggle('hidden', !isTyping);
            }
            const profileBadge = document.getElementById('active-profile-badge');
            if (profileBadge) {
                const bits = [];
                if (profile && profile.business_name) bits.push(profile.business_name);
                if (profile && profile.business_category) bits.push(profile.business_category);
                if (profile && profile.area) bits.push(profile.area);
                if (bits.length > 0) {
                    profileBadge.innerText = `🏢 ${bits.join(' • ')}`;
                    profileBadge.title = profile.website_url
                        ? `${bits.join(' • ')} | Site: ${profile.website_url}`
                        : (profile.has_website ? `${bits.join(' • ')} | Website: ${profile.has_website}` : bits.join(' • '));
                    profileBadge.classList.remove('hidden');
                } else {
                    profileBadge.classList.add('hidden');
                }
            }
        }

        function renderTypingBubbleHtml() {
            return `
                <div id="live-typing-bubble" class="flex items-center justify-end animate-pulse">
                    <div class="bg-[#d9fdd3] text-slate-800 border border-emerald-200/70 rounded-2xl rounded-tr-sm px-3.5 py-2.5 shadow-xs space-y-1">
                        <div class="flex items-center space-x-2">
                            <span class="text-[10px] font-extrabold text-emerald-700">Support Agent (AI)</span>
                        </div>
                        <div class="flex items-center space-x-1.5 py-0.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-600 animate-bounce" style="animation-delay: 0ms;"></span>
                            <span class="w-2 h-2 rounded-full bg-emerald-600 animate-bounce" style="animation-delay: 150ms;"></span>
                            <span class="w-2 h-2 rounded-full bg-emerald-600 animate-bounce" style="animation-delay: 300ms;"></span>
                            <span class="text-[11px] font-bold text-emerald-800 italic ml-1">typing...</span>
                        </div>
                    </div>
                </div>
            `;
        }

        function appendOptimisticChatTyping(customerMessageText) {
            const container = document.getElementById('messages-container');
            if (!container) return;
            localTypingPhone = currentPhone;
            updateActiveCustomerProfileUI(null, true);
            if (customerMessageText) {
                const msgHtml = `
                    <div class="flex items-center justify-start">
                        <div class="bg-white text-slate-900 border border-slate-200/80 rounded-2xl rounded-tl-sm text-xs px-3.5 py-2.5 max-w-[85%] md:max-w-[75%] shadow-sm break-words space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-extrabold text-slate-700">${escapeHtml(currentContactName || 'Customer')}</span>
                            </div>
                            <div class="whitespace-pre-wrap leading-relaxed text-[13px]">${escapeHtml(customerMessageText)}</div>
                            <div class="flex items-center justify-end space-x-1.5 pt-0.5 text-[10px] text-slate-500"><span>Just now</span></div>
                        </div>
                    </div>
                `;
                if (lastRenderedCount === 0) container.innerHTML = msgHtml;
                else container.insertAdjacentHTML('beforeend', msgHtml);
            }
            const existingTyping = document.getElementById('live-typing-bubble');
            if (existingTyping) existingTyping.remove();
            container.insertAdjacentHTML('beforeend', renderTypingBubbleHtml());
            setTimeout(() => scrollChatToBottom(true), 15);
        }

        async function loadMessages(shouldScroll = true) {
            if (!currentPhone) return;
            const reqPhone = currentPhone;
            try {
                const res = await fetch(`/api/dashboard/messages?phone=${encodeURIComponent(reqPhone)}`);
                if (res.status === 403 && reqPhone === currentPhone) {
                    currentPhone = null;
                    activeChatOrder = null;
                    renderChatOrderWorkflowBar(null);
                    const box = document.getElementById('messages-container');
                    if (box) box.innerHTML = `<div class="h-full flex items-center justify-center text-slate-400 text-xs p-6 text-center">This chat has moved to another department stage.</div>`;
                    await fetchData(true);
                    return;
                }
                if (res.ok && reqPhone === currentPhone) {
                    const data = await res.json();
                    const isBotActive = data.bot_enabled !== false && data.bot_enabled !== 0;
                    updateBotStatusPill(isBotActive);
                    if (!isBotActive) {
                        const agentRadio = document.getElementById('role-agent');
                        if (agentRadio) agentRadio.checked = true;
                    }
                    const prevOrderKey = activeChatOrder ? `${activeChatOrder.id}:${activeChatOrder.stage}:${activeChatOrder.invoice_number}:${activeChatOrder.final_bill_amount}` : 'none';
                    activeChatOrder = data.active_order || null;
                    const newOrderKey = activeChatOrder ? `${activeChatOrder.id}:${activeChatOrder.stage}:${activeChatOrder.invoice_number}:${activeChatOrder.final_bill_amount}` : 'none';
                    renderChatOrderWorkflowBar(activeChatOrder);
                    if (prevOrderKey !== newOrderKey) {
                        fetchTemplates(reqPhone);
                    }
                    const isTyping = Boolean(data.is_typing || (localTypingPhone && localTypingPhone === reqPhone));
                    updateActiveCustomerProfileUI(data.customer_profile || null, isTyping);
                    renderMessages(data.messages || [], shouldScroll, isTyping);
                }
            } catch (e) {
                console.error("Message load error:", e);
            }
        }

        let isUserScrolledUp = false;
        let lastRenderedCount = 0;

        function scrollChatToBottom(smooth = true) {
            const container = document.getElementById('messages-container');
            if (!container) return;
            if (smooth) {
                container.scrollTo({ top: container.scrollHeight, behavior: 'smooth' });
            } else {
                container.scrollTop = container.scrollHeight;
            }
            isUserScrolledUp = false;
            const btn = document.getElementById('scroll-bottom-btn');
            const unreadBadge = document.getElementById('scroll-unread-badge');
            if (btn) {
                btn.classList.add('hidden');
                btn.classList.remove('flex');
            }
            if (unreadBadge) unreadBadge.classList.add('hidden');
        }

        function setupScrollListener() {
            const container = document.getElementById('messages-container');
            if (!container || container.dataset.scrollBound) return;
            container.dataset.scrollBound = "true";
            container.addEventListener('scroll', () => {
                const distanceFromBottom = container.scrollHeight - container.scrollTop - container.clientHeight;
                isUserScrolledUp = distanceFromBottom > 90;
                const btn = document.getElementById('scroll-bottom-btn');
                if (btn) {
                    if (isUserScrolledUp && container.scrollHeight > container.clientHeight) {
                        btn.classList.remove('hidden');
                        btn.classList.add('flex');
                    } else {
                        btn.classList.add('hidden');
                        btn.classList.remove('flex');
                        const unreadBadge = document.getElementById('scroll-unread-badge');
                        if (unreadBadge) unreadBadge.classList.add('hidden');
                    }
                }
            });
        }

        function renderMessages(messages, shouldScroll = true, isTyping = false) {
            messages = Array.isArray(messages) ? messages : [];
            const container = document.getElementById('messages-container');
            setupScrollListener();
            if (messages.length === 0 && !isTyping) {
                container.innerHTML = `<div class="h-full flex items-center justify-center text-slate-500 text-xs">No messages in this chat yet.</div>`;
                lastRenderedCount = 0;
                return;
            }

            const countChanged = messages.length !== lastRenderedCount;
            const wasScrolledUp = isUserScrolledUp;
            lastRenderedCount = messages.length;

            let html = messages.map(m => {
                const isOutbound = m.direction === 'outbound';
                const alignment = isOutbound ? 'justify-end' : 'justify-start';
                const bubbleBg = isOutbound ? 'bg-[#d9fdd3] text-slate-900 border border-emerald-200/50 rounded-tr-sm' : 'bg-white text-slate-900 border border-slate-200/80 rounded-tl-sm';
                const senderLabel = isOutbound ? (m.sender_name || 'Support Agent') : escapeHtml(m.sender_name || 'Customer');
                const engineTag = m.ai_model ? `<span class="text-[9px] px-1.5 py-0.2 bg-emerald-100 text-emerald-800 rounded font-bold mr-1"><i class="fas fa-robot mr-1"></i>${escapeHtml(m.ai_model)}</span>` : '';
                const isAdminRole = currentUser && currentUser.role === 'superadmin';
                const canUseAi = currentUser && ['superadmin', 'sales'].includes(currentUser.role);
                const triggerBtn = (!isOutbound && canUseAi) ? `<button onclick="triggerAiReplyForPrompt(decodeURIComponent('${encodeURIComponent(m.message || '')}'))" title="Generate AI Reply to this" class="ml-2 text-[10px] text-emerald-600 hover:text-emerald-800 font-bold underline"><i class="fas fa-wand-magic-sparkles mr-0.5"></i>AI Reply</button>` : '';

                const isChecked = selectedMessageIds.has(m.id);
                const selectCheckbox = (isSelectMode && isAdminRole) ? `
                    <div class="flex items-center self-center ${isOutbound ? 'order-2 pl-2.5' : 'order-1 pr-2.5'}">
                        <input type="checkbox" class="msg-select-cb w-4 h-4 rounded text-emerald-600 focus:ring-0 cursor-pointer" data-id="${m.id}" ${isChecked ? 'checked' : ''} onchange="handleMessageSelectToggle(${m.id})">
                    </div>
                ` : '';

                const singleDeleteBtn = (!isSelectMode && isAdminRole) ? `
                    <button onclick="deleteSingleMessage(${m.id})" title="Delete message" class="opacity-60 md:opacity-0 md:group-hover:opacity-100 text-slate-300 hover:text-red-500 transition text-[11px] ml-1.5 p-0.5">
                        <i class="fas fa-trash"></i>
                    </button>
                ` : '';

                let mediaBlock = '';
                const buildDownloadHref = (u) => u && u.includes('/api/dashboard/media-proxy') ? (u + (u.includes('?') ? '&' : '?') + 'download=1') : u;
                if (m.media_type === 'image' && m.media_url) {
                    const imgName = escapeHtml(m.media_filename || 'Image.jpg');
                    const safeUrl = escapeHtml(m.media_url);
                    mediaBlock = `
                        <div class="mb-1.5 overflow-hidden rounded-xl border border-slate-200/60 max-w-full sm:max-w-[280px] relative group/img">
                            <button type="button" onclick="openFilePreviewModal('${safeUrl}', '${imgName}', 'image')" class="block w-full text-left cursor-pointer" title="Click to preview image">
                                <img src="${safeUrl}" class="w-full h-auto max-h-64 object-cover hover:opacity-95 transition rounded-xl" loading="lazy" />
                            </button>
                            <a href="${escapeHtml(buildDownloadHref(m.media_url))}" target="_blank" download="${imgName}" title="Download Image" class="absolute bottom-2 right-2 p-1.5 rounded-lg bg-slate-900/70 text-white hover:bg-emerald-600 text-[10px] shadow">
                                <i class="fas fa-download"></i>
                            </a>
                        </div>
                    `;
                } else if (m.media_type === 'document' && m.media_url) {
                    const docName = escapeHtml(m.media_filename || 'Document.pdf');
                    const safeUrl = escapeHtml(m.media_url);
                    mediaBlock = `
                        <div class="mb-1.5 p-2.5 bg-white/95 rounded-xl border border-slate-200/80 flex items-center justify-between space-x-2 max-w-full sm:max-w-[300px] shadow-xs">
                            <div class="flex items-center space-x-2.5 min-w-0 cursor-pointer" onclick="openFilePreviewModal('${safeUrl}', '${docName}', 'document')">
                                <div class="w-9 h-9 rounded-lg bg-red-50 text-red-600 flex items-center justify-center font-bold text-sm flex-shrink-0 border border-red-100">
                                    <i class="fas fa-file-pdf"></i>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-slate-800 truncate">${docName}</p>
                                    <span class="text-[10px] text-slate-400 font-medium">Document • Click to view</span>
                                </div>
                            </div>
                            <div class="flex items-center space-x-1 flex-shrink-0">
                                <button type="button" onclick="openFilePreviewModal('${safeUrl}', '${docName}', 'document')" class="p-1.5 text-slate-500 hover:text-indigo-600 hover:bg-slate-100 rounded-lg transition" title="Preview Document">
                                    <i class="fas fa-eye text-xs"></i>
                                </button>
                                <a href="${escapeHtml(buildDownloadHref(m.media_url))}" target="_blank" download="${docName}" class="p-1.5 text-slate-500 hover:text-emerald-600 hover:bg-slate-100 rounded-lg transition" title="Download Document">
                                    <i class="fas fa-download text-xs"></i>
                                </a>
                            </div>
                        </div>
                    `;
                } else if (m.media_type === 'video' && m.media_url) {
                    const vidName = escapeHtml(m.media_filename || 'Video.mp4');
                    const safeUrl = escapeHtml(m.media_url);
                    mediaBlock = `
                        <div class="mb-1.5 overflow-hidden rounded-xl border border-slate-200/60 max-w-full sm:max-w-[280px] bg-black/5">
                            <video controls preload="metadata" src="${safeUrl}" class="w-full max-h-60 rounded-t-xl"></video>
                            <div class="flex items-center justify-between px-2.5 py-1.5 bg-white text-[11px]">
                                <button type="button" onclick="openFilePreviewModal('${safeUrl}', '${vidName}', 'video')" class="font-bold text-indigo-600 hover:underline"><i class="fas fa-expand mr-1"></i>Preview</button>
                                <a href="${escapeHtml(buildDownloadHref(m.media_url))}" target="_blank" download="${vidName}" class="font-bold text-emerald-600 hover:underline"><i class="fas fa-download mr-1"></i>Download</a>
                            </div>
                        </div>
                    `;
                } else if (m.media_type === 'audio' && m.media_url) {
                    mediaBlock = `
                        <div class="mb-1.5 p-2 bg-white/95 rounded-xl border border-slate-200/80 max-w-full sm:max-w-[280px]">
                            <div class="flex items-center space-x-1.5 text-[10px] font-bold text-emerald-700 mb-1">
                                <i class="fas fa-microphone"></i><span>Voice Note</span>
                            </div>
                            <audio controls preload="metadata" src="${m.media_url}" class="w-full h-8"></audio>
                        </div>
                    `;
                }

                return `
                    <div class="flex items-center ${alignment} group">
                        ${selectCheckbox}
                        <div class="${bubbleBg} ${isOutbound && isSelectMode ? 'order-1' : ''} text-xs px-3.5 py-2.5 rounded-2xl max-w-[85%] md:max-w-[75%] shadow-sm break-words space-y-1 relative transition" ${isSelectMode ? `onclick="handleMessageSelectToggle(${m.id})" style="cursor: pointer"` : ''}>
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <span class="text-[11px] font-extrabold ${isOutbound ? 'text-emerald-700' : 'text-slate-700'}">${senderLabel}</span>
                                <div class="flex items-center">
                                    ${triggerBtn}
                                    ${singleDeleteBtn}
                                </div>
                            </div>
                            ${mediaBlock}
                            ${m.message ? `<div class="whitespace-pre-wrap break-words [overflow-wrap:anywhere] leading-relaxed text-[13px]">${escapeHtml(m.message)}</div>` : ''}
                            <div class="flex items-center justify-end space-x-1.5 pt-0.5 text-[10px] text-slate-500">
                                ${engineTag}
                                <span>${formatTime(m.created_at)}</span>
                                ${isOutbound ? '<i class="fas fa-check-double text-emerald-600 text-[10px]"></i>' : ''}
                            </div>
                        </div>
                    </div>
                `;
            }).join('');

            if (isTyping) {
                html += renderTypingBubbleHtml();
            }
            container.innerHTML = html;

            // Smart scrolling:
            // 1. If explicit scroll requested (shouldScroll == true, e.g. chat clicked or message sent): scroll to bottom
            // 2. If already at bottom and new messages arrived or typing started: auto-scroll to bottom
            // 3. If user scrolled up reading history: preserve their scroll position & show badge on down button
            if (shouldScroll || (!wasScrolledUp && (countChanged || isTyping))) {
                setTimeout(() => scrollChatToBottom(false), 20);
            } else if (wasScrolledUp && countChanged) {
                const unreadBadge = document.getElementById('scroll-unread-badge');
                if (unreadBadge) unreadBadge.classList.remove('hidden');
            }
        }

        async function triggerAiReplyForCurrent() {
            if (!currentPhone) {
                alert("Please select a conversation first.");
                return;
            }
            appendOptimisticChatTyping('');
            try {
                await fetch('/api/dashboard/trigger-ai-reply', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ phone: currentPhone })
                });
            } finally {
                localTypingPhone = null;
            }
            await fetchData(true);
        }

        async function triggerAiReplyForPrompt(prompt) {
            if (!currentPhone) return;
            appendOptimisticChatTyping('');
            try {
                await fetch('/api/dashboard/trigger-ai-reply', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ phone: currentPhone, prompt: prompt })
                });
            } finally {
                localTypingPhone = null;
            }
            await fetchData(true);
        }

        async function handleRoleChange(role) {
            if (!currentPhone) return;
            if (role === 'agent') {
                // When agent mode is selected, pause AI bot immediately so customer responses aren't auto-answered by bot!
                await toggleContactBot(false, false);
                document.getElementById('send-meta-cloud').checked = true;
            } else if (role === 'customer') {
                // Test customer mode: re-enable AI bot
                await toggleContactBot(true, false);
            }
        }

        async function toggleContactBot(enabled, syncRadio = false) {
            if (!currentPhone) return;
            const targetState = !!enabled;
            const prevState = currentChatBotEnabled;
            updateBotStatusPill(targetState);
            if (syncRadio) {
                const agentRadio = document.getElementById('role-agent');
                const custRadio = document.getElementById('role-customer');
                if (!targetState && agentRadio) agentRadio.checked = true;
                if (targetState && custRadio) custRadio.checked = true;
            }
            try {
                const res = await fetch('/api/dashboard/contact/bot-toggle', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ phone: currentPhone, enabled: targetState })
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.success === false) {
                    updateBotStatusPill(prevState);
                    alert('❌ Could not toggle AI Bot: ' + (data.error || 'Server error'));
                    return;
                }
                const activeConv = (allConversations || []).find(c => c.phone_number === currentPhone);
                if (activeConv) activeConv.bot_enabled = targetState;
                filterConversations();
                await fetchData(false);
            } catch (e) {
                updateBotStatusPill(prevState);
                console.error("Failed to toggle bot:", e);
                alert('❌ Network error while toggling AI Bot.');
            }
        }

        function updateBotStatusPill(enabled) {
            currentChatBotEnabled = !!enabled;
            const pill = document.getElementById('bot-status-pill');
            const quickBtn = document.getElementById('chat-bot-quick-toggle-btn');
            const checkbox = document.getElementById('contact-bot-checkbox');
            const menuCheckbox = document.getElementById('menu-contact-bot-checkbox');
            const menuSub = document.getElementById('menu-bot-status-sub');

            if (checkbox) checkbox.checked = !!enabled;
            if (menuCheckbox) menuCheckbox.checked = !!enabled;

            if (quickBtn) {
                if (!currentPhone) {
                    quickBtn.classList.add('hidden');
                    quickBtn.classList.remove('flex');
                } else {
                    quickBtn.classList.remove('hidden');
                    quickBtn.classList.add('flex');
                    if (enabled) {
                        quickBtn.className = "flex items-center space-x-1.5 px-2.5 py-1.5 rounded-xl border text-[11px] font-extrabold transition shadow-xs flex-shrink-0 bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100";
                        quickBtn.title = "AI Auto-Reply is ON (will answer customer & share live order status) — Click to pause";
                        quickBtn.innerHTML = `<span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse flex-shrink-0"></span><i class="fas fa-robot"></i><span>AI ON</span>`;
                    } else {
                        quickBtn.className = "flex items-center space-x-1.5 px-2.5 py-1.5 rounded-xl border text-[11px] font-extrabold transition shadow-xs flex-shrink-0 bg-amber-50 text-amber-800 border-amber-300 hover:bg-amber-100";
                        quickBtn.title = "AI Auto-Reply is Paused — Click to turn AI back ON";
                        quickBtn.innerHTML = `<span class="w-2 h-2 rounded-full bg-amber-500 flex-shrink-0"></span><i class="fas fa-user-tie"></i><span>AI OFF • Turn ON</span>`;
                    }
                }
            }

            if (pill) {
                if (enabled) {
                    pill.className = "text-[11px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 flex items-center";
                    pill.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1 animate-pulse"></span> AI Active`;
                } else {
                    pill.className = "text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 flex items-center";
                    pill.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-amber-500 mr-1"></span> AI Paused (Human Agent)`;
                }
            }

            if (menuSub) {
                if (enabled) {
                    menuSub.className = "text-[10px] text-emerald-600 font-semibold";
                    menuSub.innerText = "Bot is Active";
                } else {
                    menuSub.className = "text-[10px] text-amber-600 font-semibold";
                    menuSub.innerText = "Paused for Agent";
                }
            }
        }

        async function sendReply(e) {
            e.preventDefault();
            if (!currentPhone) {
                alert("Please select a conversation or simulate a message first.");
                return;
            }

            const input = document.getElementById('reply-input');
            const msg = input.value.trim();
            if (!msg) return;

            const role = document.querySelector('input[name="reply_role"]:checked').value;
            const sendViaMeta = document.getElementById('send-meta-cloud').checked;
            const btn = document.getElementById('send-reply-btn');

            if (role === 'agent') {
                updateBotStatusPill(false);
            }

            input.disabled = true;
            btn.disabled = true;
            if (role === 'customer' || role === 'ai') {
                appendOptimisticChatTyping(role === 'customer' ? msg : '');
            }

            try {
                const res = await fetch('/api/dashboard/send', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        phone: currentPhone,
                        name: currentContactName,
                        message: msg,
                        role: role,
                        send_via_meta: sendViaMeta
                    })
                });

                if (res.ok) {
                    const data = await res.json().catch(() => ({}));
                    input.value = '';
                    if (sendViaMeta && data.meta_sent === false) {
                        const rawResp = typeof data.api_response === 'string' ? data.api_response : JSON.stringify(data.api_response || '');
                        if (rawResp.includes('131047') || rawResp.toLowerCase().includes('re-engagement')) {
                            alert("⚠️ WhatsApp 24-Hour Rule: This new customer hasn't messaged you yet, so Meta blocks free-text messages.\n\n👉 Please use 'Insert Template' (or Templates tab) to send an approved WhatsApp Template first!");
                        } else {
                            alert("⚠️ Message saved locally, but Meta could not deliver it:\n" + rawResp.slice(0, 220));
                        }
                    }
                } else {
                    const err = await res.json();
                    alert("Error: " + (err.error || 'Failed to send message'));
                }
            } catch (err) {
                alert("Network error: " + err.message);
            } finally {
                localTypingPhone = null;
                document.getElementById('active-typing-badge')?.classList.add('hidden');
                input.disabled = false;
                btn.disabled = false;
                input.focus();
                await fetchData(true);
            }
        }

        // AI Sandbox Testing
        async function runAiSandboxTest(promptText) {
            if (!promptText) return;
            document.getElementById('sandbox-prompt').value = promptText;
            const output = document.getElementById('sandbox-output');
            const meta = document.getElementById('sandbox-meta');
            const btn = document.getElementById('sandbox-btn');

            btn.disabled = true;
            output.innerHTML = `<span class="text-slate-400 italic"><i class="fas fa-spinner fa-spin mr-1"></i> Generating AI Bot reply...</span>`;
            meta.innerText = "Engine: Generating...";

            try {
                const res = await fetch('/api/dashboard/test-ai', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ prompt: promptText, phone: currentPhone || '' })
                });
                if (res.ok) {
                    const data = await res.json();
                    output.innerText = data.reply;
                    meta.innerHTML = `<span class="text-emerald-600 font-bold">${data.engine}</span> • <span class="text-slate-500">${data.latency_ms} ms</span>`;
                } else {
                    output.innerText = "Error generating AI response.";
                }
            } catch (err) {
                output.innerText = "Network Error: " + err.message;
            } finally {
                btn.disabled = false;
            }
        }

        // Templates System
        async function fetchTemplates(phone = null) {
            try {
                const targetPhone = phone || currentPhone || '';
                const url = targetPhone
                    ? `/api/dashboard/templates?phone=${encodeURIComponent(targetPhone)}&name=${encodeURIComponent(currentContactName || '')}`
                    : '/api/dashboard/templates';
                const res = await fetch(url);
                if (res.ok) {
                    const data = await res.json();
                    allTemplates = data.templates || [];
                    if (data.active_order !== undefined && targetPhone && targetPhone === currentPhone) {
                        activeChatOrder = data.active_order || activeChatOrder;
                    }
                    renderQuickTemplates();
                    renderTemplatesGrid();
                    renderTemplatePicker();
                }
            } catch (e) {
                console.error("Templates fetch error:", e);
            }
        }

        function pickRealDisplayName(explicitName, phone = '') {
            const val = String(explicitName || '').trim();
            if (!val) return '';
            const low = val.toLowerCase();
            const digits = String(phone || '').replace(/\D/g, '');
            if (['customer', 'lead', 'user', 'unknown', 'business', 'business lead', 'valued business', 'there', 'campaign outreach', 'support agent', 'support broadcast', 'support agent (ai)', 'printingtask support', 'undefined', 'null'].includes(low)) return '';
            if (/^(lead|business|unnamed lead|contact)\s*#?\d+$/.test(low)) return '';
            if (/^\d+$/.test(val) || (digits && val === digits)) return '';
            return val;
        }

        function resolveTemplateClientSide(rawContent, recipient = {}, explicitOrder = null) {
            let raw = String(rawContent || '');
            if (!raw || !raw.includes('{{')) return raw;

            const phone = String(recipient.phone || currentPhone || '').replace(/\D/g, '');
            const curDigits = String(currentPhone || '').replace(/\D/g, '');
            const convMatch = (allConversations || []).find(c => String(c.phone_number || '').replace(/\D/g, '') === phone);
            const order = explicitOrder
                || recipient.active_order
                || (phone && curDigits && phone === curDigits ? activeChatOrder : null)
                || (convMatch && convMatch.active_order)
                || null;

            const realName = pickRealDisplayName(recipient.name || (order && order.customer_name) || (phone === curDigits ? currentContactName : ''), phone) || 'there';
            const business = pickRealDisplayName(recipient.business_name || recipient.name || '', phone) || (realName !== 'there' ? realName : 'your business');
            const area = (recipient.area || '').trim() || 'your area';
            const category = (recipient.category || '').trim() || 'Printing';

            if (!order) {
                raw = raw.replace(/order\s+\*?\{\{\s*order_code\s*\}\}\*?\s*\(\{\{\s*(?:title|order_title)\s*\}\}\)/gi, 'your printing order');
                raw = raw.replace(/along\s+with\s+Invoice\s+\*?\{\{\s*invoice_number\s*\}\}\*?/gi, 'along with your bill');
            }

            const estNum = order ? Number(order.estimated_amount || 0) : 0;
            const finalNum = order ? Number(Number(order.final_bill_amount || 0) > 0 ? order.final_bill_amount : estNum) : 0;
            const advNum = order ? Number(order.advance_paid || 0) : 0;
            const balNum = order ? Number(order.balance_due !== undefined && order.balance_due !== null ? order.balance_due : Math.max(0, finalNum - advNum)) : 0;
            const designerFallback = (currentUser && currentUser.role === 'designer' && currentUser.name) ? currentUser.name : 'our design team';

            const replMap = {
                name: realName,
                customer_name: realName,
                user_name: realName,
                phone: phone,
                business: business,
                business_name: business,
                company: business,
                company_name: business,
                area: area,
                city: area,
                locality: area,
                location: area,
                category: category,
                business_category: category,
                industry: category,
                order_code: (order && order.order_code) ? order.order_code : 'New Order',
                title: (order && order.title) ? order.title : 'Printing Order',
                order_title: (order && order.title) ? order.title : 'Printing Order',
                service: (order && order.service_type) ? order.service_type : 'Printing Services',
                service_type: (order && order.service_type) ? order.service_type : 'Printing Services',
                quantity: (order && order.quantity) ? order.quantity : '1',
                qty: (order && order.quantity) ? order.quantity : '1',
                size: (order && order.size_specs) ? order.size_specs : 'Standard',
                size_specs: (order && order.size_specs) ? order.size_specs : 'Standard',
                requirements: (order && order.requirements) ? order.requirements : '',
                designer_name: (order && order.designer_name) ? order.designer_name : designerFallback,
                production_name: (order && order.production_name) ? order.production_name : 'our production team',
                accounts_name: (order && order.accounts_name) ? order.accounts_name : 'our accounts team',
                dispatch_name: (order && order.dispatch_name) ? order.dispatch_name : 'our dispatch team',
                sales_name: (order && order.sales_name) ? order.sales_name : 'our sales team',
                invoice_number: (order && order.invoice_number) ? order.invoice_number : 'Pending',
                estimated_amount: estNum.toFixed(2),
                final_bill_amount: finalNum.toFixed(2),
                advance_paid: advNum.toFixed(2),
                balance_due: balNum.toFixed(2),
                dispatch_tracking: (order && order.dispatch_tracking) ? order.dispatch_tracking : 'Out for delivery / Ready at counter',
                delivery_address: (order && order.delivery_address) ? order.delivery_address : '',
                due_date: (order && order.due_date) ? order.due_date : 'Scheduled soon',
                date_time: (order && order.due_date) ? order.due_date : 'Scheduled soon',
                datetime: (order && order.due_date) ? order.due_date : 'Scheduled soon',
                date: (order && order.due_date) ? order.due_date : 'Scheduled soon',
                stage: (order && order.stage_meta && order.stage_meta.label) ? order.stage_meta.label : 'In Progress'
            };

            return raw.replace(/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/g, (match, key) => {
                const k = String(key || '').toLowerCase();
                return Object.prototype.hasOwnProperty.call(replMap, k) ? String(replMap[k]) : match;
            });
        }

        function applyTemplateById(id) {
            const tpl = (allTemplates || []).find(t => t.id == id);
            if (!tpl) return;
            const resolved = (tpl.resolved_content && !tpl.resolved_content.includes('{{'))
                ? tpl.resolved_content
                : resolveTemplateClientSide(tpl.content || '', { phone: currentPhone, name: currentContactName }, activeChatOrder);
            applyTemplate(resolved);
        }

        function renderQuickTemplates() {
            const bar = document.getElementById('quick-templates-bar');
            if (!bar) return;
            bar.innerHTML = allTemplates.slice(0, 4).map(t => `
                <button type="button" onclick="applyTemplateById(${t.id})" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-lg text-xs font-medium border border-slate-200 flex-shrink-0 transition truncate max-w-[160px]">
                    ${escapeHtml(t.title)}
                </button>
            `).join('');
        }

        function renderTemplatesGrid() {
            const grid = document.getElementById('templates-grid');
            if (!allTemplates.length) {
                grid.innerHTML = `<div class="p-8 text-center text-slate-400 col-span-full">No templates created yet.</div>`;
                return;
            }
            grid.innerHTML = allTemplates.map(t => `
                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-3.5 sm:p-4 flex flex-col justify-between space-y-3 hover:shadow-sm transition min-w-0">
                    <div class="min-w-0">
                        <div class="flex items-start justify-between gap-2">
                            <h4 class="font-bold text-slate-900 text-sm min-w-0 break-words">${escapeHtml(t.title)}</h4>
                            <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 text-[10px] font-bold flex-shrink-0">${escapeHtml(t.category)}</span>
                        </div>
                        <p class="text-xs text-slate-600 whitespace-pre-wrap break-words [overflow-wrap:anywhere] mt-2.5 leading-relaxed bg-white p-3 rounded-xl border border-slate-200">${escapeHtml(t.content)}</p>
                    </div>
                    <div class="flex items-center justify-between pt-2 border-t border-slate-200/80">
                        <button onclick="openTemplateBulkModal(${t.id})" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition flex items-center gap-1.5">
                            <i class="fas fa-paper-plane"></i> Use Template
                        </button>
                        <button onclick="deleteTemplate(${t.id})" class="text-slate-400 hover:text-red-500 p-1.5 transition"><i class="fas fa-trash"></i></button>
                    </div>
                </div>
            `).join('');
        }

        function renderTemplatePicker() {
            const list = document.getElementById('template-picker-list');
            if (!list) return;
            list.innerHTML = allTemplates.map(t => {
                const resolved = (t.resolved_content && !t.resolved_content.includes('{{'))
                    ? t.resolved_content
                    : resolveTemplateClientSide(t.content || '', { phone: currentPhone, name: currentContactName }, activeChatOrder);
                const needsOrder = Boolean(t.requires_order || /\{\{\s*(?:order_code|invoice_number)\s*\}\}/i.test(t.content || '') || t.stage_key);
                const dbPill = activeChatOrder
                    ? `<span class="text-[9px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">Auto-filled: #${escapeHtml(activeChatOrder.order_code)}</span>`
                    : (needsOrder
                        ? `<span class="text-[9px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">No order yet (generic fallback)</span>`
                        : '');
                return `
                    <div onclick="applyTemplateById(${t.id}); closeTemplateSelectorModal();"
                         data-template-id="${t.id}"
                         data-resolved-content="${escapeHtml(resolved)}"
                         class="p-3.5 bg-slate-50 hover:bg-emerald-50 rounded-2xl border border-slate-200 cursor-pointer transition space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <h4 class="font-bold text-slate-900 truncate">${escapeHtml(t.title)}</h4>
                            <div class="flex items-center gap-1.5 flex-shrink-0">
                                ${dbPill}
                                <span class="text-[10px] font-bold text-slate-500">${escapeHtml(t.category)}</span>
                            </div>
                        </div>
                        <p class="text-xs text-slate-700 whitespace-pre-wrap break-words leading-relaxed">${escapeHtml(resolved)}</p>
                    </div>
                `;
            }).join('');
        }

        function applyTemplate(rawContent) {
            const replaced = resolveTemplateClientSide(rawContent, {
                phone: currentPhone,
                name: currentContactName
            }, activeChatOrder);
            const agentRadio = document.getElementById('role-agent');
            if (agentRadio) agentRadio.checked = true;
            const replyInput = document.getElementById('reply-input');
            if (replyInput) {
                replyInput.value = replaced;
                replyInput.focus();
            }
        }

        async function fetchMetaTemplates() {
            const grid = document.getElementById('meta-templates-grid');
            const badge = document.getElementById('meta-templates-count-badge');
            if (!grid) return;
            try {
                const res = await fetch('/api/dashboard/meta-templates');
                const data = await res.json();
                const tpls = data.all_templates || data.templates || [];
                if (badge) {
                    const appCount = tpls.filter(t => String(t.status || '').toUpperCase() === 'APPROVED').length;
                    badge.textContent = `${appCount} Approved / ${tpls.length} Total`;
                }
                if (tpls.length === 0) {
                    grid.innerHTML = `<div class="col-span-full text-xs text-slate-500 p-3 bg-white rounded-xl border border-emerald-100">${escapeHtml(data.error || 'No Meta templates found yet. Click Create Template to submit one to Meta!')}</div>`;
                    return;
                }
                const stColors = {
                    APPROVED: 'bg-emerald-100 text-emerald-800 border-emerald-200',
                    PENDING: 'bg-amber-100 text-amber-800 border-amber-200',
                    REJECTED: 'bg-red-100 text-red-700 border-red-200'
                };
                grid.innerHTML = tpls.map(t => {
                    const st = String(t.status || 'UNKNOWN').toUpperCase();
                    const cls = stColors[st] || 'bg-slate-100 text-slate-700 border-slate-200';
                    const bodyTxt = t.body_text || '(Template body)';
                    return `
                        <div class="bg-white border border-emerald-200/80 rounded-xl p-3 flex flex-col justify-between space-y-2 shadow-xs">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-extrabold text-xs text-slate-900 truncate">${escapeHtml(t.name)}</div>
                                    <div class="text-[10px] text-slate-500 font-semibold">${escapeHtml(t.language || 'en_US')} • ${escapeHtml(t.category || '')}</div>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border ${cls} flex-shrink-0">${escapeHtml(st)}</span>
                            </div>
                            <p class="text-[11px] text-slate-600 line-clamp-3 whitespace-pre-wrap">${escapeHtml(bodyTxt)}</p>
                            <div class="flex items-center justify-end pt-1 border-t border-slate-100">
                                <button type="button" onclick="deleteMetaTemplate('${escapeHtml(t.name)}')" class="text-[11px] font-bold text-red-500 hover:text-red-700">Delete</button>
                            </div>
                        </div>
                    `;
                }).join('');
            } catch (e) {
                if (badge) badge.textContent = 'Error';
            }
        }

        async function deleteMetaTemplate(name) {
            if (!confirm(`Delete Meta template "${name}" from WhatsApp Manager?`)) return;
            const res = await fetch(`/api/dashboard/meta-templates?name=${encodeURIComponent(name)}`, { method: 'DELETE' });
            const data = await res.json();
            if (!data.success) alert('Delete error: ' + (data.error || 'Failed'));
            fetchMetaTemplates();
        }

        function openCreateTemplateModal() { document.getElementById('template-create-modal').classList.remove('hidden'); }
        function closeCreateTemplateModal() { document.getElementById('template-create-modal').classList.add('hidden'); }

        async function handleCreateTemplateSubmit(e) {
            e.preventDefault();
            const title = document.getElementById('tpl-title').value.trim();
            const category = document.getElementById('tpl-category').value;
            const content = document.getElementById('tpl-content').value.trim();
            const stageKey = document.getElementById('tpl-stage-key')?.value || '';
            const isApproval = !!document.getElementById('tpl-is-approval')?.checked;
            const submitMeta = document.getElementById('tpl-submit-meta')?.checked;
            const metaCat = document.getElementById('tpl-meta-category')?.value || 'UTILITY';
            const metaLang = document.getElementById('tpl-meta-language')?.value || 'en_US';

            await fetch('/api/dashboard/templates', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ title, category, content, stage_key: stageKey, is_approval_template: isApproval })
            });

            if (submitMeta) {
                const mRes = await fetch('/api/dashboard/meta-templates', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        name: title,
                        category: metaCat,
                        language: metaLang,
                        body_text: content
                    })
                });
                const mData = await mRes.json();
                if (mData.success) {
                    alert(`✅ Submitted to Meta WhatsApp!\nTemplate: ${mData.name}\nStatus: ${mData.status || 'PENDING'}\n\nOnce Meta marks it APPROVED (usually 1–5 mins), you can send it to new customers.`);
                } else {
                    alert(`⚠️ Saved locally, but Meta rejected the template:\n${mData.error || 'Check template text/name rules'}`);
                }
            }

            closeCreateTemplateModal();
            document.getElementById('tpl-title').value = '';
            document.getElementById('tpl-content').value = '';
            if (document.getElementById('tpl-stage-key')) document.getElementById('tpl-stage-key').value = '';
            if (document.getElementById('tpl-is-approval')) document.getElementById('tpl-is-approval').checked = false;
            fetchTemplates();
            fetchMetaTemplates();
        }

        async function deleteTemplate(id) {
            if (!confirm("Delete this template?")) return;
            await fetch(`/api/dashboard/templates?id=${id}`, { method: 'DELETE' });
            fetchTemplates();
        }

        async function openTemplateSelectorModal() {
            renderTemplatePicker();
            document.getElementById('template-picker-modal').classList.remove('hidden');
            if (currentPhone) {
                await fetchTemplates(currentPhone);
            }
        }
        function closeTemplateSelectorModal() { document.getElementById('template-picker-modal').classList.add('hidden'); }

        // ==================== TEMPLATE MULTI-USER BULK SEND ====================
        let tplBulkSelectedPhones = new Set();
        let currentBulkTemplateTitle = '';
        let currentBulkTemplateId = null;

        function getMergedTemplateBulkDirectory() {
            const map = new Map();
            (allConversations || []).forEach(c => {
                const digits = normalizePhoneDigits(String(c.phone_number || '').replace(/\D/g, ''), false);
                if (!digits || digits.length < 10) return;
                map.set(digits, {
                    phone: digits,
                    name: pickRealDisplayName(c.sender_name, digits) || '',
                    last_message: c.last_message || '',
                    last_time: c.last_time || '',
                    free_window_active: c.free_window_active === true,
                    area: '',
                    category: ''
                });
            });
            (allLeads || []).forEach(l => {
                const digits = normalizePhoneDigits(String(l.phone_number || '').replace(/\D/g, ''), false);
                if (!digits || digits.length < 10) return;
                const notes = String(l.notes || '');
                const noteParts = notes.includes('•') ? notes.split('•').map(s => s.trim()) : [];
                const existing = map.get(digits);
                const leadRealName = pickRealDisplayName(l.name, digits);
                if (existing) {
                    if (!existing.name && leadRealName) existing.name = leadRealName;
                    if (noteParts[0] && !existing.category) existing.category = noteParts[0];
                    if (noteParts[1] && !existing.area) existing.area = noteParts[1];
                } else {
                    map.set(digits, {
                        phone: digits,
                        name: leadRealName || '',
                        last_message: notes ? `CRM Lead: ${notes}` : 'CRM Lead',
                        last_time: l.created_at || '',
                        free_window_active: false,
                        category: noteParts[0] || '',
                        area: noteParts[1] || ''
                    });
                }
            });
            return Array.from(map.values());
        }

        function openTemplateBulkModal(templateIdOrTitle, rawContent) {
            let title = 'Message Template';
            let content = '';

            if (typeof templateIdOrTitle === 'number' || (typeof templateIdOrTitle === 'string' && /^\d+$/.test(templateIdOrTitle))) {
                const found = (allTemplates || []).find(t => t.id == templateIdOrTitle);
                if (found) {
                    currentBulkTemplateId = found.id;
                    title = found.title;
                    content = found.content;
                }
            } else if (typeof templateIdOrTitle === 'string') {
                title = templateIdOrTitle || 'Message Template';
                content = rawContent || '';
            }

            currentBulkTemplateTitle = title;

            const modalTitleEl = document.getElementById('tpl-bulk-modal-title');
            if (modalTitleEl) modalTitleEl.innerText = `Send Template: ${title}`;

            const contentEl = document.getElementById('tpl-bulk-content');
            if (contentEl) {
                contentEl.value = content;
                contentEl.oninput = () => {
                    const countEl = document.getElementById('tpl-bulk-char-count');
                    if (countEl) countEl.innerText = `${contentEl.value.length} chars`;
                    updateTemplateBulkCount();
                };
            }
            const countEl = document.getElementById('tpl-bulk-char-count');
            if (countEl) countEl.innerText = `${content.length} chars`;

            // Reset search & custom inputs
            const searchInput = document.getElementById('tpl-bulk-search');
            if (searchInput) searchInput.value = '';

            const customInput = document.getElementById('tpl-bulk-custom-numbers');
            if (customInput) customInput.value = '';

            // Reset progress
            const progBox = document.getElementById('tpl-bulk-progress-box');
            if (progBox) progBox.classList.add('hidden');
            const logBox = document.getElementById('tpl-bulk-result-log');
            if (logBox) logBox.innerHTML = '';

            // Reset selected contacts
            tplBulkSelectedPhones.clear();
            if (currentPhone) {
                const normCur = normalizePhoneDigits(String(currentPhone).replace(/\D/g, ''), false) || currentPhone;
                tplBulkSelectedPhones.add(normCur);
            }

            if (allLeads.length === 0 && typeof loadLeadsTable === 'function') {
                loadLeadsTable().then(() => {
                    populateTemplateBulkContacts(document.getElementById('tpl-bulk-search')?.value || '');
                    updateTemplateBulkCount();
                });
            }

            populateTemplateBulkContacts('');
            updateTemplateBulkCount();

            const modal = document.getElementById('template-bulk-modal');
            if (modal) modal.classList.remove('hidden');
        }

        function closeTemplateBulkModal() {
            const modal = document.getElementById('template-bulk-modal');
            if (modal) modal.classList.add('hidden');
        }

        function populateTemplateBulkContacts(filter = '') {
            const listEl = document.getElementById('tpl-bulk-contacts-list');
            if (!listEl) return;

            const filterLower = (filter || '').toLowerCase().trim();
            const directory = getMergedTemplateBulkDirectory();
            const convs = directory.filter(c => {
                if (!filterLower) return true;
                const name = (c.name || '').toLowerCase();
                const phone = (c.phone || '').toLowerCase();
                return name.includes(filterLower) || phone.includes(filterLower);
            });

            if (convs.length === 0) {
                if (directory.length === 0) {
                    listEl.innerHTML = `
                        <div class="p-6 text-center text-slate-400">
                            <i class="fas fa-address-book text-2xl mb-2 opacity-50"></i>
                            <p class="font-medium text-xs">No active chat contacts or CRM leads found.</p>
                            <p class="text-[11px] text-slate-400 mt-1">You can add numbers below (supports <code>Name, Phone</code> or plain numbers).</p>
                        </div>
                    `;
                } else {
                    listEl.innerHTML = `
                        <div class="p-6 text-center text-slate-400 text-xs">
                            No contacts match "${escapeHtml(filter)}".
                        </div>
                    `;
                }
                return;
            }

            listEl.innerHTML = convs.map(c => {
                const isSelected = tplBulkSelectedPhones.has(c.phone);
                const safeName = escapeHtml(c.name || `+${c.phone}`);
                const safePhone = escapeHtml(c.phone || '');
                const previewMsg = escapeHtml(c.last_message || 'No prior message');
                const isFreeWindow = c.free_window_active === true;

                return `
                    <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl hover:bg-emerald-50/60 cursor-pointer transition select-none ${isSelected ? 'bg-emerald-50/80 border border-emerald-200' : 'bg-white border border-slate-100'}"
                         onclick="tplBulkToggleContact('${safePhone}', event)">
                        <div class="flex items-center space-x-2.5 sm:space-x-3 min-w-0 flex-1 overflow-hidden">
                            <input type="checkbox"
                                   id="tpl-contact-check-${safePhone}"
                                   ${isSelected ? 'checked' : ''}
                                   onclick="event.stopPropagation(); tplBulkToggleContact('${safePhone}')"
                                   class="rounded text-emerald-600 focus:ring-emerald-500 w-4 h-4 cursor-pointer flex-shrink-0">
                            <div class="w-8 h-8 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center font-bold text-xs flex-shrink-0">
                                ${safeName.charAt(0).toUpperCase()}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                                    <span class="font-bold text-slate-900 truncate max-w-full">${safeName}</span>
                                    <span class="text-[11px] font-mono text-slate-500">(+${safePhone})</span>
                                    ${isFreeWindow ? '<span class="text-[9px] font-bold px-1.5 py-0.2 rounded bg-emerald-100 text-emerald-700">24h Free</span>' : ''}
                                </div>
                                <p class="text-[11px] text-slate-500 truncate">${previewMsg}</p>
                            </div>
                        </div>
                        <span class="hidden sm:inline text-[10px] text-slate-400 font-medium whitespace-nowrap pl-2 flex-shrink-0">
                            ${c.last_time ? escapeHtml(c.last_time) : ''}
                        </span>
                    </div>
                `;
            }).join('');
        }

        function tplBulkToggleContact(phone, event) {
            if (!phone) return;
            if (tplBulkSelectedPhones.has(phone)) {
                tplBulkSelectedPhones.delete(phone);
            } else {
                tplBulkSelectedPhones.add(phone);
            }

            const searchInput = document.getElementById('tpl-bulk-search');
            populateTemplateBulkContacts(searchInput ? searchInput.value : '');
            updateTemplateBulkCount();
        }

        function tplBulkSelectAll() {
            const searchInput = document.getElementById('tpl-bulk-search');
            const filterLower = (searchInput?.value || '').toLowerCase().trim();
            getMergedTemplateBulkDirectory().forEach(c => {
                if (!filterLower ||
                    (c.name || '').toLowerCase().includes(filterLower) ||
                    (c.phone || '').toLowerCase().includes(filterLower)) {
                    if (c.phone) tplBulkSelectedPhones.add(c.phone);
                }
            });
            populateTemplateBulkContacts(filterLower);
            updateTemplateBulkCount();
        }

        function tplBulkClearAll() {
            tplBulkSelectedPhones.clear();
            const searchInput = document.getElementById('tpl-bulk-search');
            populateTemplateBulkContacts(searchInput ? searchInput.value : '');
            updateTemplateBulkCount();
        }

        function filterTemplateBulkContacts() {
            const searchInput = document.getElementById('tpl-bulk-search');
            populateTemplateBulkContacts(searchInput ? searchInput.value : '');
        }

        function getTemplateBulkAllRecipients() {
            const recipientMap = new Map();
            const dirByPhone = new Map();
            getMergedTemplateBulkDirectory().forEach(d => dirByPhone.set(d.phone, d));

            tplBulkSelectedPhones.forEach(p => {
                const digits = normalizePhoneDigits(String(p || '').replace(/\D/g, ''), false) || String(p || '').replace(/\D/g, '');
                if (digits && digits.length >= 10) {
                    const meta = dirByPhone.get(digits) || {};
                    recipientMap.set(digits, {
                        phone: digits,
                        name: meta.name || '',
                        business_name: meta.name || '',
                        area: meta.area || '',
                        category: meta.category || ''
                    });
                }
            });

            const customArea = document.getElementById('tpl-bulk-custom-numbers');
            if (customArea && customArea.value) {
                const lines = customArea.value.split(/[\n;]+/);
                for (const rawLine of lines) {
                    const line = rawLine.trim();
                    if (!line) continue;
                    // Support either "Name, Phone" on a line or multiple numbers separated by commas
                    const commaParts = line.split(',');
                    if (commaParts.length === 2 && !extractPhoneNumber(commaParts[0], { strict: true }) && extractPhoneNumber(commaParts[1], { strict: false })) {
                        const phone = extractPhoneNumber(commaParts[1], { strict: false });
                        const customName = commaParts[0].trim();
                        if (phone && !recipientMap.has(phone)) {
                            recipientMap.set(phone, { phone, name: customName, business_name: customName, area: '', category: '' });
                        }
                    } else {
                        for (const tok of commaParts) {
                            const phone = extractPhoneNumber(tok, { strict: false });
                            if (phone && !recipientMap.has(phone)) {
                                const meta = dirByPhone.get(phone) || {};
                                recipientMap.set(phone, {
                                    phone,
                                    name: meta.name || '',
                                    business_name: meta.name || '',
                                    area: meta.area || '',
                                    category: meta.category || ''
                                });
                            }
                        }
                    }
                }
            }

            return Array.from(recipientMap.values());
        }

        function updateTemplateBulkCount() {
            const recipients = getTemplateBulkAllRecipients();
            const badge = document.getElementById('tpl-bulk-selected-badge');
            if (badge) {
                badge.innerText = `${recipients.length} selected`;
                if (recipients.length > 0) {
                    badge.className = 'text-[11px] font-extrabold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full';
                } else {
                    badge.className = 'text-[11px] font-extrabold text-slate-500 bg-slate-100 border border-slate-200 px-2 py-0.5 rounded-full';
                }
            }

            const sendLabel = document.getElementById('tpl-bulk-send-label');
            if (sendLabel) {
                sendLabel.innerText = `Send to Selected (${recipients.length})`;
            }

            const sendBtn = document.getElementById('tpl-bulk-send-btn');
            if (sendBtn) {
                sendBtn.disabled = recipients.length === 0;
            }

            // Live resolved preview (eliminates literal {{name}})
            const previewEl = document.getElementById('tpl-bulk-live-preview');
            const contentEl = document.getElementById('tpl-bulk-content');
            if (previewEl && contentEl) {
                const sampleRecip = recipients[0] || { phone: currentPhone || '', name: currentContactName || '' };
                const resolved = resolveTemplateClientSide(contentEl.value || '', sampleRecip);
                const who = pickRealDisplayName(sampleRecip.name, sampleRecip.phone) || (sampleRecip.phone ? `+${sampleRecip.phone}` : 'recipient');
                previewEl.innerHTML = `<span class="font-bold text-emerald-800">Preview (${escapeHtml(who)}):</span> ${escapeHtml(resolved || '...')}`;
            }
        }

        function tplBulkSendToActiveChatOnly() {
            const contentEl = document.getElementById('tpl-bulk-content');
            const message = contentEl ? contentEl.value : '';
            if (!message.trim()) {
                alert('Please enter template message content first.');
                return;
            }
            closeTemplateBulkModal();
            applyTemplate(message);
            switchTab('chats');
        }

        async function executeTemplateBulkSend() {
            const recipients = getTemplateBulkAllRecipients();
            const contentEl = document.getElementById('tpl-bulk-content');
            const message = (contentEl?.value || '').trim();
            const sendMeta = document.getElementById('tpl-bulk-meta-api')?.checked ?? true;
            const saveLeads = document.getElementById('tpl-bulk-save-leads')?.checked ?? true;

            if (recipients.length === 0) {
                alert('Please select at least one recipient or enter custom phone numbers.');
                return;
            }
            if (!message) {
                alert('Please enter template message content.');
                return;
            }

            const confirmMsg = `Send personalized template to ${recipients.length} contact(s)${sendMeta ? ' via official Meta WhatsApp' : ' (simulated)'}?`;
            const okToProceed = await confirmWithBillingEstimate(recipients.map(r => r.phone), confirmMsg);
            if (!okToProceed) return;

            const sendBtn = document.getElementById('tpl-bulk-send-btn');
            const progBox = document.getElementById('tpl-bulk-progress-box');
            const progText = document.getElementById('tpl-bulk-progress-text');
            const progPct = document.getElementById('tpl-bulk-progress-pct');
            const progBar = document.getElementById('tpl-bulk-progress-bar');
            const logBox = document.getElementById('tpl-bulk-result-log');

            if (sendBtn) sendBtn.disabled = true;
            if (progBox) progBox.classList.remove('hidden');
            if (progText) progText.innerHTML = `<i class="fas fa-spinner fa-spin mr-1"></i> Sending to ${recipients.length} recipients...`;
            if (progBar) progBar.style.width = '5%';
            if (progPct) progPct.innerText = '5%';
            if (logBox) logBox.innerHTML = `<div>🚀 Starting personalized template dispatch to ${recipients.length} recipient(s)...</div>`;

            let totalSent = 0;
            let totalFailed = 0;
            const CHUNK_SIZE = 5;

            try {
                for (let i = 0; i < recipients.length; i += CHUNK_SIZE) {
                    const chunk = recipients.slice(i, i + CHUNK_SIZE);
                    const pct = Math.round((i / recipients.length) * 100);
                    if (progBar) progBar.style.width = `${Math.max(5, pct)}%`;
                    if (progPct) progPct.innerText = `${pct}%`;

                    const payload = {
                        personalized_messages: chunk.map(r => ({
                            phone: r.phone,
                            name: r.name || '',
                            category: r.category || '',
                            area: r.area || '',
                            message: resolveTemplateClientSide(message, r)
                        })),
                        send_via_meta: sendMeta,
                        add_as_leads: saveLeads,
                        lead_source: `Template: ${currentBulkTemplateTitle || 'Direct Send'}`
                    };

                    const res = await fetch('/api/dashboard/broadcast', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(payload)
                    });

                    const data = await res.json();
                    if (!res.ok || data.error) {
                        throw new Error(data.error || 'Failed to dispatch template batch');
                    }

                    totalSent += (data.sent || 0);
                    totalFailed += (data.failed || 0);
                    if (logBox && Array.isArray(data.results)) {
                        data.results.forEach(r => {
                            const ok = r.status === 'sent' || r.status === 'simulated';
                            logBox.innerHTML += `<div class="${ok ? 'text-emerald-700' : 'text-rose-600'}">${ok ? '✅' : '❌'} ${escapeHtml(r.name || r.phone)}: ${escapeHtml(r.status)} ${r.error ? `(${escapeHtml(r.error)})` : ''}</div>`;
                        });
                        logBox.scrollTop = logBox.scrollHeight;
                    }
                }

                if (progBar) progBar.style.width = '100%';
                if (progPct) progPct.innerText = '100%';
                if (progText) progText.innerHTML = `<i class="fas fa-check-circle text-emerald-600 mr-1"></i> Completed!`;
                if (logBox) {
                    logBox.innerHTML += `<div class="text-emerald-700 font-bold mt-1">🏁 Finished: ${totalSent} sent, ${totalFailed} failed (Total: ${recipients.length})</div>`;
                }

                if (typeof fetchData === 'function') fetchData();
                if (typeof loadLeadsTable === 'function') loadLeadsTable();

                setTimeout(() => {
                    alert(`Template successfully dispatched: ${totalSent} sent, ${totalFailed} failed!`);
                    closeTemplateBulkModal();
                }, 800);
            } catch (err) {
                console.error('Template bulk send error:', err);
                if (progText) progText.innerHTML = `<i class="fas fa-circle-exclamation text-rose-600 mr-1"></i> Send failed`;
                if (logBox) {
                    logBox.innerHTML += `<div class="text-rose-600 font-bold mt-1">❌ Error: ${escapeHtml(err.message)}</div>`;
                }
                alert('Template send failed: ' + err.message);
            } finally {
                if (sendBtn) sendBtn.disabled = false;
            }
        }

        // Bookings
        async function fetchBookings() {
            try {
                const res = await fetch('/api/dashboard/bookings');
                if (res.ok) {
                    const data = await res.json();
                    const list = data.bookings || [];
                    const tbody = document.getElementById('bookings-tbody');
                    if (list.length === 0) {
                        tbody.innerHTML = `<tr><td colspan="7" class="p-8 text-center text-slate-400">No bookings recorded yet. Inbound customer booking messages appear here automatically!</td></tr>`;
                        return;
                    }

                    tbody.innerHTML = list.map(b => {
                        const statusColors = {
                            confirmed: 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            pending: 'bg-amber-50 text-amber-700 border-amber-200',
                            completed: 'bg-blue-50 text-blue-700 border-blue-200',
                            cancelled: 'bg-red-50 text-red-700 border-red-200'
                        };
                        const badgeClass = statusColors[b.status] || statusColors.pending;

                        return `
                            <tr class="hover:bg-slate-50 transition">
                                <td class="p-3.5 font-bold text-slate-900">${escapeHtml(b.customer_name)}</td>
                                <td class="p-3.5 font-mono font-medium text-emerald-700">${b.phone_number}</td>
                                <td class="p-3.5 text-slate-800 font-medium">${escapeHtml(b.service_requested)}</td>
                                <td class="p-3.5 text-slate-600">${escapeHtml(b.booking_date_time)}</td>
                                <td class="p-3.5">
                                    <select onchange="updateBookingStatus(${b.id}, this.value)" class="px-2.5 py-1 rounded-lg text-xs font-bold border ${badgeClass} bg-white focus:outline-none">
                                        <option value="confirmed" ${b.status === 'confirmed' ? 'selected' : ''}>Confirmed</option>
                                        <option value="pending" ${b.status === 'pending' ? 'selected' : ''}>Pending</option>
                                        <option value="completed" ${b.status === 'completed' ? 'selected' : ''}>Completed</option>
                                        <option value="cancelled" ${b.status === 'cancelled' ? 'selected' : ''}>Cancelled</option>
                                    </select>
                                </td>
                                <td class="p-3.5 text-slate-500 truncate max-w-xs">${escapeHtml(b.notes || '')}</td>
                                <td class="p-3.5 text-right">
                                    <button onclick="selectChat('${b.phone_number}', '${escapeHtml(b.customer_name)}'); switchTab('chats');" class="px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 font-bold hover:bg-emerald-600 hover:text-white transition">
                                        <i class="fas fa-comment mr-1"></i> Chat
                                    </button>
                                </td>
                            </tr>
                        `;
                    }).join('');
                }
            } catch (e) {
                console.error("Bookings error:", e);
            }
        }

        async function updateBookingStatus(id, status) {
            await fetch('/api/dashboard/bookings/update', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id, status })
            });
            fetchData();
        }

        function openAddBookingModal() {
            document.getElementById('book-phone').value = currentPhone || '+14155550199';
            document.getElementById('book-name').value = currentContactName || 'Customer';
            document.getElementById('booking-modal').classList.remove('hidden');
        }
        function openBookCurrentContactModal() { openAddBookingModal(); }
        function closeBookingModal() { document.getElementById('booking-modal').classList.add('hidden'); }

        async function handleAddBookingSubmit(e) {
            e.preventDefault();
            const phone = document.getElementById('book-phone').value.trim();
            const name = document.getElementById('book-name').value.trim();
            const service = document.getElementById('book-service').value.trim();
            const dateTime = document.getElementById('book-time').value.trim();
            const status = document.getElementById('book-status').value;

            await fetch('/api/dashboard/bookings/add', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ phone, name, service, date_time: dateTime, status })
            });

            closeBookingModal();
            fetchData(true);
        }

        // Webhooks
        async function fetchWebhooks() {
            try {
                const res = await fetch('/api/dashboard/webhooks');
                if (res.ok) {
                    const data = await res.json();
                    const container = document.getElementById('webhook-logs-container');
                    const logs = data.logs || [];
                    if (logs.length === 0) {
                        container.innerHTML = `<div class="p-8 text-center text-slate-400">No webhook logs yet. Send a message to /api/webhook to test.</div>`;
                        return;
                    }
                    container.innerHTML = logs.map(l => `
                        <div class="bg-slate-50 border border-slate-200 rounded-2xl p-3.5 sm:p-4 space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-1.5 font-mono text-xs">
                                <div class="flex items-center space-x-2 min-w-0">
                                    <span class="px-2 py-0.5 rounded-lg ${l.method === 'POST' ? 'bg-blue-100 text-blue-800' : 'bg-emerald-100 text-emerald-800'} font-bold flex-shrink-0">${l.method}</span>
                                    <span class="text-slate-800 font-bold break-all">${l.endpoint}</span>
                                </div>
                                <span class="text-slate-400 text-[11px] flex-shrink-0">${l.created_at}</span>
                            </div>
                            <pre class="bg-white p-3 rounded-xl border border-slate-200 text-xs text-slate-700 overflow-x-auto font-mono max-h-36">${escapeHtml(l.payload || '')}</pre>
                        </div>
                    `).join('');
                }
            } catch (e) {
                console.error("Webhook logs error:", e);
            }
        }

        // Media Attachment Modal
        function openMediaModal() {
            if (!currentPhone) {
                alert("Please select a conversation first.");
                return;
            }
            document.getElementById('media-modal').classList.remove('hidden');
        }

        function closeMediaModal() {
            document.getElementById('media-modal').classList.add('hidden');
            document.getElementById('media-upload-form').reset();
            const pre = document.getElementById('media-pre-preview');
            if (pre) { pre.classList.add('hidden'); pre.innerHTML = ''; }
            const hdWrap = document.getElementById('media-hd-pdf-wrap');
            const hdChk = document.getElementById('media-hd-pdf-checkbox');
            if (hdWrap) hdWrap.classList.add('hidden');
            if (hdChk) hdChk.checked = false;
            const prog = document.getElementById('media-upload-progress');
            if (prog) prog.classList.add('hidden');
            updateMediaFileInput();
        }

        function updateMediaFileInput() {
            const mediaType = document.querySelector('input[name="modal_media_type"]:checked').value;
            const fileInput = document.getElementById('media-file-input');
            if (mediaType === 'image') {
                fileInput.accept = "image/jpeg,image/png,image/webp";
            } else {
                fileInput.accept = ".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.cdr,.ai,.psd,.tif,.tiff,.jpg,.jpeg,.png,.webp,.mp4";
            }
        }

        function previewSelectedUploadFile() {
            const fileInput = document.getElementById('media-file-input');
            const pre = document.getElementById('media-pre-preview');
            const hdWrap = document.getElementById('media-hd-pdf-wrap');
            const hdChk = document.getElementById('media-hd-pdf-checkbox');
            if (!fileInput || !pre) return;
            const file = fileInput.files && fileInput.files[0];
            if (!file) {
                pre.classList.add('hidden');
                pre.innerHTML = '';
                if (hdWrap) hdWrap.classList.add('hidden');
                if (hdChk) hdChk.checked = false;
                return;
            }

            const sizeMB = (file.size / (1024 * 1024)).toFixed(2);
            const ext = (file.name.split('.').pop() || '').toLowerCase();
            const isImg = (file.type || '').startsWith('image/') || ['jpg', 'jpeg', 'png', 'webp'].includes(ext);
            const isHeavyImg = isImg && file.size > 4.8 * 1024 * 1024;
            const isRawPrint = ['cdr', 'ai', 'psd', 'zip', 'rar', 'tif', 'tiff', 'svg'].includes(ext);

            if (hdWrap && hdChk) {
                if (isImg) {
                    hdWrap.classList.remove('hidden');
                    hdChk.checked = isHeavyImg;
                } else {
                    hdWrap.classList.add('hidden');
                    hdChk.checked = false;
                }
            }

            let warnNote = '';
            if (file.size > 100 * 1024 * 1024) {
                warnNote = `<p class="text-[11px] font-bold text-red-600 mt-1">⚠️ File is ${sizeMB} MB. Meta WhatsApp caps documents at 100 MB.</p>`;
            } else if (isHeavyImg) {
                warnNote = `<p class="text-[11px] font-bold text-emerald-700 mt-1">✨ High-res image (${sizeMB} MB &gt; 5 MB) will be auto-wrapped into a Lossless HD PDF (up to 100 MB) so your customer gets 100% print clarity on WhatsApp!</p>`;
            } else if (isRawPrint) {
                warnNote = `<p class="text-[11px] font-bold text-indigo-700 mt-1">ℹ️ Print source format (.${escapeHtml(ext)}) will be saved for Production &amp; sent to the customer via a direct download link.</p>`;
            }

            if (isImg && file.size < 25 * 1024 * 1024) {
                const objUrl = URL.createObjectURL(file);
                pre.innerHTML = `
                    <div class="flex items-center space-x-3">
                        <img src="${objUrl}" class="w-12 h-12 rounded-lg object-cover border border-slate-200 flex-shrink-0" />
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-bold text-slate-800 truncate">${escapeHtml(file.name)}</p>
                            <p class="text-[11px] text-slate-500">${sizeMB} MB</p>
                            ${warnNote}
                        </div>
                    </div>`;
            } else {
                pre.innerHTML = `
                    <div class="flex items-center space-x-3">
                        <div class="w-10 h-10 rounded-lg bg-red-50 text-red-600 flex items-center justify-center flex-shrink-0 border border-red-100"><i class="fas fa-file-alt"></i></div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-bold text-slate-800 truncate">${escapeHtml(file.name)}</p>
                            <p class="text-[11px] text-slate-500">${sizeMB} MB</p>
                            ${warnNote}
                        </div>
                    </div>`;
            }
            pre.classList.remove('hidden');
        }

        function openFilePreviewModal(url, filename, mediaType) {
            const modal = document.getElementById('file-preview-modal');
            const titleEl = document.getElementById('preview-modal-filename');
            const bodyEl = document.getElementById('preview-modal-body');
            const openLink = document.getElementById('preview-modal-open-link');
            const dlLink = document.getElementById('preview-modal-download-link');
            if (!modal || !bodyEl) return;

            const safeName = filename || 'File Preview';
            const dlUrl = url && url.includes('/api/dashboard/media-proxy') ? (url + (url.includes('?') ? '&' : '?') + 'download=1') : url;
            if (titleEl) titleEl.textContent = safeName;
            if (openLink) openLink.href = url;
            if (dlLink) { dlLink.href = dlUrl; dlLink.setAttribute('download', safeName); }

            const lower = (safeName + ' ' + url).toLowerCase();
            if (mediaType === 'image' || /\.(jpg|jpeg|png|webp|gif)(\?|&|$)/i.test(lower)) {
                bodyEl.innerHTML = `<img src="${escapeHtml(url)}" class="max-w-full max-h-full object-contain rounded-xl shadow" />`;
            } else if (mediaType === 'video' || /\.(mp4|mov|webm)(\?|&|$)/i.test(lower)) {
                bodyEl.innerHTML = `<video controls autoplay src="${escapeHtml(url)}" class="max-w-full max-h-full rounded-xl shadow"></video>`;
            } else if (/\.pdf(\?|&|$)/i.test(lower) || /\.txt(\?|&|$)/i.test(lower) || mediaType === 'document') {
                if (/\.(cdr|ai|psd|zip|rar|xlsx|xls|doc|docx)(\?|&|$)/i.test(lower)) {
                    bodyEl.innerHTML = `
                        <div class="bg-white p-6 rounded-2xl border border-slate-200 text-center space-y-3 max-w-md shadow-sm">
                            <div class="w-14 h-14 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-2xl mx-auto"><i class="fas fa-file-archive"></i></div>
                            <h4 class="font-extrabold text-sm text-slate-900 break-all">${escapeHtml(safeName)}</h4>
                            <p class="text-xs text-slate-500">This print/archive format cannot be rendered directly inside a browser tab. Click below to download it cleanly.</p>
                            <a href="${escapeHtml(dlUrl)}" download="${escapeHtml(safeName)}" class="inline-flex items-center space-x-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold"><i class="fas fa-download"></i><span>Download File</span></a>
                        </div>`;
                } else {
                    bodyEl.innerHTML = `<iframe src="${escapeHtml(url)}" class="w-full h-full rounded-xl border-0 bg-white"></iframe>`;
                }
            } else {
                bodyEl.innerHTML = `<iframe src="${escapeHtml(url)}" class="w-full h-full rounded-xl border-0 bg-white"></iframe>`;
            }

            modal.classList.remove('hidden');
        }

        function closeFilePreviewModal() {
            const modal = document.getElementById('file-preview-modal');
            const bodyEl = document.getElementById('preview-modal-body');
            if (bodyEl) bodyEl.innerHTML = '';
            if (modal) modal.classList.add('hidden');
        }

        async function submitMediaUpload(e) {
            e.preventDefault();
            if (!currentPhone) return;

            const fileInput = document.getElementById('media-file-input');
            const file = fileInput.files[0];
            if (!file) {
                alert("Please select a file to send.");
                return;
            }
            if (file.size > 100 * 1024 * 1024) {
                alert("Meta WhatsApp limits file attachments to a maximum of 100 MB.");
                return;
            }

            const mediaType = document.querySelector('input[name="modal_media_type"]:checked').value;
            const caption = document.getElementById('media-caption-input').value.trim();
            const sendViaMeta = document.getElementById('media-send-meta').checked;
            const btn = document.getElementById('media-submit-btn');
            const progWrap = document.getElementById('media-upload-progress');
            const progBar = document.getElementById('media-progress-bar');
            const progText = document.getElementById('media-progress-text');

            btn.disabled = true;
            btn.innerHTML = `<i class="fas fa-spinner fa-spin mr-1"></i> Uploading & Sending...`;
            if (progWrap) progWrap.classList.remove('hidden');
            if (progBar) progBar.style.width = '0%';
            if (progText) progText.textContent = 'Starting upload...';

            const sendAsHdPdf = !!document.getElementById('media-hd-pdf-checkbox')?.checked;
            try {
                const formData = new FormData();
                formData.append('phone', currentPhone);
                formData.append('caption', caption);
                formData.append('media_type', mediaType);
                formData.append('send_via_meta', sendViaMeta);
                formData.append('send_as_hd_pdf', sendAsHdPdf ? '1' : '0');
                formData.append('file', file);

                const result = await new Promise((resolve, reject) => {
                    const xhr = new XMLHttpRequest();
                    xhr.open('POST', '/api/dashboard/send-media', true);
                    if (authToken) xhr.setRequestHeader('Authorization', 'Bearer ' + authToken);
                    xhr.timeout = 300000; // 5 minutes for >10MB uploads
                    xhr.upload.onprogress = (ev) => {
                        if (ev.lengthComputable) {
                            const pct = Math.min(99, Math.round((ev.loaded / ev.total) * 100));
                            const loadedMB = (ev.loaded / (1024 * 1024)).toFixed(1);
                            const totalMB = (ev.total / (1024 * 1024)).toFixed(1);
                            if (progBar) progBar.style.width = pct + '%';
                            if (progText) progText.textContent = pct < 99 ? `Uploading: ${pct}% (${loadedMB} / ${totalMB} MB)` : `Sending to Meta WhatsApp...`;
                        }
                    };
                    xhr.onload = () => {
                        let parsed = {};
                        try { parsed = JSON.parse(xhr.responseText || '{}'); } catch (_) {}
                        resolve({ ok: xhr.status >= 200 && xhr.status < 300, status: xhr.status, data: parsed });
                    };
                    xhr.onerror = () => reject(new Error('Network connection failed during upload.'));
                    xhr.ontimeout = () => reject(new Error('Upload timed out after 5 minutes.'));
                    xhr.send(formData);
                });

                if (result.ok) {
                    if (progBar) progBar.style.width = '100%';
                    closeMediaModal();
                    if (sendViaMeta && result.data.meta_sent === false) {
                        const rawResp = typeof result.data.api_response === 'string' ? result.data.api_response : JSON.stringify(result.data.api_response || '');
                        alert("⚠️ File saved in chat, but Meta could not send it on WhatsApp:\n" + rawResp.slice(0, 260));
                    }
                    await fetchData(true);
                } else {
                    alert("Failed to send attachment (" + result.status + "): " + (result.data.error || 'Server upload limit or timeout error'));
                }
            } catch (err) {
                alert("Upload error: " + err.message);
            } finally {
                btn.disabled = false;
                btn.innerHTML = `<i class="fas fa-paper-plane text-xs"></i> <span>Send Attachment</span>`;
            }
        }

        // Add New Customer Modal
        async function openAddCustomerModal() {
            document.getElementById('add-customer-modal').classList.remove('hidden');
            const sel = document.getElementById('add-cust-template');
            if (sel) {
                try {
                    const res = await fetch('/api/dashboard/meta-templates');
                    if (res.ok) {
                        const data = await res.json();
                        const tpls = data.templates || [];
                        if (tpls.length > 0) {
                            sel.innerHTML = tpls.map(t => {
                                const hasVar = (t.body_text || '').includes('{{1}}') ? '1' : '0';
                                return `<option value="${escapeHtml(t.name)}|${escapeHtml(t.language || 'en_US')}|${hasVar}">${escapeHtml(t.name)} (${escapeHtml(t.language || 'en_US')} • ${escapeHtml(t.category || 'TEMPLATE')})</option>`;
                            }).join('') + '<option value="">-- None (Only save customer) --</option>';
                        }
                    }
                } catch (_) {}
            }
        }
        function closeAddCustomerModal() { document.getElementById('add-customer-modal').classList.add('hidden'); }

        async function handleAddCustomerSubmit(e) {
            e.preventDefault();
            let rawPhone = (document.getElementById('add-cust-phone')?.value || '').replace(/[^0-9]/g, '');
            if (rawPhone.length === 10) rawPhone = '91' + rawPhone;
            const name = (document.getElementById('add-cust-name')?.value || '').trim() || 'Customer';
            const businessName = (document.getElementById('add-cust-business')?.value || '').trim();
            const category = (document.getElementById('add-cust-category')?.value || '').trim() || 'Customer';
            const firstMsg = (document.getElementById('add-cust-message')?.value || '').trim();
            const notes = (document.getElementById('add-cust-notes')?.value || '').trim();
            const btn = document.getElementById('add-cust-submit-btn');

            if (!rawPhone) { alert('Please enter a valid phone number.'); return; }
            if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span>Saving...</span>'; }

            try {
                await fetch('/api/dashboard/leads', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        phone: rawPhone,
                        name: name,
                        business_name: businessName,
                        category: category,
                        status: 'New',
                        source: 'Manual Add'
                    })
                });
                await fetch('/api/dashboard/contact/profile', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        phone: rawPhone,
                        tags: category,
                        notes: notes
                    })
                });

                // If user selected a Meta Approved Template OR entered custom text, dispatch via Broadcast/Meta engine
                const tplVal = (document.getElementById('add-cust-template')?.value || '').trim();
                if (tplVal || firstMsg) {
                    const [tplName, tplLang, hasVar] = tplVal ? tplVal.split('|') : ['', 'en_US', '0'];
                    const tplParams = (hasVar === '1') ? [name || 'Customer'] : [];
                    const sendRes = await fetch('/api/dashboard/broadcast', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            personalized_messages: [{
                                phone: rawPhone,
                                name: name,
                                category: category,
                                template_name: tplName || '',
                                template_language: tplLang || 'en_US',
                                template_params: tplParams,
                                message: firstMsg || (tplName ? `📋 [Template: ${tplName}]` : '')
                            }],
                            send_via_meta: true,
                            add_as_leads: false
                        })
                    });
                    const sendData = await sendRes.json().catch(() => ({}));
                    if (sendData.failed > 0 && sendData.results && sendData.results[0]) {
                        const rawResp = String(sendData.results[0].api_response || '');
                        alert("⚠️ Meta Delivery Failed:\n" + rawResp.slice(0, 260));
                    }
                }

                closeAddCustomerModal();
                document.getElementById('add-cust-phone').value = '';
                document.getElementById('add-cust-name').value = '';
                document.getElementById('add-cust-business').value = '';
                document.getElementById('add-cust-category').value = '';
                if (document.getElementById('add-cust-message')) document.getElementById('add-cust-message').value = '';
                document.getElementById('add-cust-notes').value = '';

                switchTab('chats');
                currentPhone = rawPhone;
                currentContactName = name;
                await fetchData(true);
                await selectChat(rawPhone, name, 'meta_whatsapp');
            } catch (err) {
                alert('Error adding customer: ' + err.message);
            } finally {
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-check"></i><span>Save &amp; Open Chat</span>'; }
            }
        }

        function copyTenantWebhookUrl() {
            const el = document.getElementById('set-webhook-url-box');
            if (!el) return;
            navigator.clipboard.writeText(el.value).then(() => {
                alert('Webhook callback URL copied: ' + el.value);
            }).catch(() => {
                el.select();
                document.execCommand('copy');
            });
        }

        // Settings Modal
        async function openSettingsModal() {
            document.getElementById('settings-modal').classList.remove('hidden');
            const res = await fetch('/api/dashboard/settings');
            if (res.ok) {
                const s = await res.json();
                const bnEl = document.getElementById('set-business-name');
                const cpEl = document.getElementById('set-custom-prompt');
                const whEl = document.getElementById('set-webhook-url-box');
                if (bnEl) bnEl.value = s.business_name || '';
                if (cpEl) cpEl.value = s.custom_system_prompt || '';
                if (whEl) whEl.value = s.webhook_url || `${window.location.origin}/api/webhook`;

                if (s.deepseek_api_key_set && document.getElementById('set-deepseek-key')) {
                    document.getElementById('set-deepseek-key').placeholder = `Configured: ${s.deepseek_api_key_masked}`;
                }
                if (document.getElementById('set-deepseek-model')) {
                    document.getElementById('set-deepseek-model').value = s.deepseek_model || 'deepseek-chat';
                }
                if (s.groq_api_key_set) document.getElementById('set-groq-key').placeholder = `Configured: ${s.groq_api_key_masked}`;
                document.getElementById('set-groq-model').value = s.groq_model || 'llama-3.3-70b-versatile';
                const sarvamEl = document.getElementById('set-sarvam-key');
                if (sarvamEl && s.sarvam_api_key_set) sarvamEl.placeholder = `Configured: ${s.sarvam_api_key_masked}`;
                if (s.whatsapp_token_set) document.getElementById('set-meta-token').placeholder = `Configured: ${s.whatsapp_token_masked}`;
                document.getElementById('set-meta-phone-id').value = s.whatsapp_phone_number_id || '';
                document.getElementById('set-meta-verify-token').value = s.whatsapp_verify_token || '';
                const appSecEl = document.getElementById('set-meta-app-secret');
                if (appSecEl && s.meta_app_secret_set) {
                    appSecEl.placeholder = `Configured: ${s.meta_app_secret_masked}`;
                }
                const whTokLbl = document.getElementById('webhook-token-label');
                if (whTokLbl) whTokLbl.innerText = s.whatsapp_verify_token || '(configured in Settings)';

                const orSec = document.getElementById('set-openrouter-section');
                if (orSec) {
                    if (s.is_admin) {
                        orSec.classList.remove('hidden');
                        const st = document.getElementById('set-openrouter-status');
                        const kEl = document.getElementById('set-openrouter-key');
                        const mEl = document.getElementById('set-openrouter-model');
                        if (st) st.textContent = s.openrouter_guard_set ? 'Active Shield' : 'Key Required';
                        if (kEl && s.openrouter_guard_masked) kEl.placeholder = `Configured: ${s.openrouter_guard_masked}`;
                        if (mEl && s.openrouter_guard_model) mEl.value = s.openrouter_guard_model;
                    } else {
                        orSec.classList.add('hidden');
                    }
                }

                // MySQL Database Config fields
                const dbDrvEl = document.getElementById('set-db-driver');
                const dbHostEl = document.getElementById('set-db-host');
                const dbPortEl = document.getElementById('set-db-port');
                const dbNameEl = document.getElementById('set-db-name');
                const dbUserEl = document.getElementById('set-db-user');
                const dbPassEl = document.getElementById('set-db-pass');
                const dbActivePill = document.getElementById('set-db-active-pill');
                const dbTestRes = document.getElementById('set-db-test-result');
                if (dbDrvEl) dbDrvEl.value = s.db_driver || 'sqlite';
                if (dbHostEl) dbHostEl.value = s.db_host || '127.0.0.1';
                if (dbPortEl) dbPortEl.value = s.db_port || '3306';
                if (dbNameEl) dbNameEl.value = s.db_name || 'u862239114_whatsapp_bot';
                if (dbUserEl) dbUserEl.value = s.db_user || '';
                if (dbPassEl) {
                    dbPassEl.value = '';
                    dbPassEl.placeholder = s.db_pass_set ? 'Configured (leave blank to keep)' : 'Enter MySQL password';
                }
                if (dbActivePill) {
                    const act = String(s.active_db_driver || 'sqlite').toUpperCase();
                    dbActivePill.textContent = `Active: ${act}`;
                    dbActivePill.className = act === 'MYSQL'
                        ? 'text-[10px] bg-emerald-100 text-emerald-900 font-extrabold px-2 py-0.5 rounded-full'
                        : 'text-[10px] bg-cyan-100 text-cyan-900 font-extrabold px-2 py-0.5 rounded-full';
                }
                if (dbTestRes) {
                    dbTestRes.textContent = s.db_last_error ? `Notice: ${s.db_last_error}` : '';
                    dbTestRes.className = s.db_last_error ? 'text-[11px] font-semibold text-amber-700' : 'text-[11px] font-semibold text-slate-600';
                }
            }
        }

        function closeSettingsModal() { document.getElementById('settings-modal').classList.add('hidden'); }

        async function testMysqlConnection() {
            const resEl = document.getElementById('set-db-test-result');
            if (resEl) {
                resEl.textContent = 'Testing MySQL connection...';
                resEl.className = 'text-[11px] font-semibold text-cyan-700';
            }
            try {
                const res = await fetch('/api/dashboard/settings/test-db', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        db_host: (document.getElementById('set-db-host')?.value || '').trim() || '127.0.0.1',
                        db_port: (document.getElementById('set-db-port')?.value || '').trim() || '3306',
                        db_name: (document.getElementById('set-db-name')?.value || '').trim(),
                        db_user: (document.getElementById('set-db-user')?.value || '').trim(),
                        db_pass: document.getElementById('set-db-pass')?.value || ''
                    })
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    if (resEl) {
                        resEl.textContent = `✅ Connected (MySQL ${data.version || ''}, ${data.tables_count || 0} tables)`;
                        resEl.className = 'text-[11px] font-bold text-emerald-700';
                    }
                } else {
                    if (resEl) {
                        resEl.textContent = `❌ ${data.error || 'Connection failed'}`;
                        resEl.className = 'text-[11px] font-bold text-red-600';
                    }
                }
            } catch (err) {
                if (resEl) {
                    resEl.textContent = `❌ ${err.message}`;
                    resEl.className = 'text-[11px] font-bold text-red-600';
                }
            }
        }

        async function handleSettingsSubmit(e) {
            e.preventDefault();
            const businessName = (document.getElementById('set-business-name')?.value || '').trim();
            const customPrompt = (document.getElementById('set-custom-prompt')?.value || '').trim();
            const deepseekKeyEl = document.getElementById('set-deepseek-key');
            const deepseekModelEl = document.getElementById('set-deepseek-model');
            const deepseekKey = deepseekKeyEl ? deepseekKeyEl.value.trim() : '';
            const deepseekModel = deepseekModelEl ? deepseekModelEl.value : 'deepseek-chat';

            const groqKey = document.getElementById('set-groq-key').value.trim();
            const groqModel = document.getElementById('set-groq-model').value;
            const sarvamKey = (document.getElementById('set-sarvam-key')?.value || '').trim();
            const metaToken = document.getElementById('set-meta-token').value.trim();
            const phoneId = document.getElementById('set-meta-phone-id').value.trim();
            const verifyToken = document.getElementById('set-meta-verify-token').value.trim();
            const metaAppSecret = (document.getElementById('set-meta-app-secret')?.value || '').trim();
            const orSec = document.getElementById('set-openrouter-section');
            const orKey = (orSec && !orSec.classList.contains('hidden')) ? (document.getElementById('set-openrouter-key')?.value || '').trim() : '';
            const orModel = (orSec && !orSec.classList.contains('hidden')) ? (document.getElementById('set-openrouter-model')?.value || '') : '';
            const dbDriver = document.getElementById('set-db-driver')?.value || 'sqlite';
            const dbHost = (document.getElementById('set-db-host')?.value || '').trim();
            const dbPort = (document.getElementById('set-db-port')?.value || '').trim();
            const dbName = (document.getElementById('set-db-name')?.value || '').trim();
            const dbUser = (document.getElementById('set-db-user')?.value || '').trim();
            const dbPass = document.getElementById('set-db-pass')?.value || '';
            const btn = document.getElementById('save-settings-btn');

            btn.disabled = true;
            btn.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Saving...`;

            const bodyPayload = {
                business_name: businessName,
                custom_system_prompt: customPrompt,
                deepseek_api_key: deepseekKey,
                deepseek_model: deepseekModel,
                groq_api_key: groqKey,
                groq_model: groqModel,
                sarvam_api_key: sarvamKey,
                whatsapp_token: metaToken,
                whatsapp_phone_number_id: phoneId,
                whatsapp_verify_token: verifyToken,
                db_driver: dbDriver,
                db_host: dbHost,
                db_port: dbPort,
                db_name: dbName,
                db_user: dbUser
            };
            if (dbPass) bodyPayload.db_pass = dbPass;
            if (metaAppSecret) bodyPayload.meta_app_secret = metaAppSecret;
            if (orKey) bodyPayload.openrouter_api_key = orKey;
            if (orModel) bodyPayload.openrouter_guard_model = orModel;

            try {
                const res = await fetch('/api/dashboard/settings', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(bodyPayload)
                });
                const resData = await res.json().catch(() => ({}));
                if (res.ok) {
                    if (businessName) {
                        const brandTitle = document.getElementById('header-brand-title');
                        if (brandTitle) brandTitle.textContent = `${businessName} Desk`;
                    }
                    const dbBadge = document.getElementById('header-db-badge');
                    if (dbBadge && resData.active_db_driver) {
                        dbBadge.textContent = 'DB: ' + String(resData.active_db_driver).toUpperCase();
                    }
                    closeSettingsModal();
                    if (resData.db_error) {
                        alert(`Settings saved, but MySQL connection fell back to SQLite:\n${resData.db_error}`);
                    } else {
                        alert(`Settings saved! Active Database: ${String(resData.active_db_driver || dbDriver).toUpperCase()}`);
                    }
                    refreshBillingUI();
                    fetchData(true);
                } else {
                    alert("Error: " + (resData.error || 'Failed to save settings'));
                }
            } catch (err) {
                alert("Error saving settings: " + err.message);
            } finally {
                btn.disabled = false;
                btn.innerHTML = `<i class="fas fa-save"></i> <span>Save Settings</span>`;
            }
        }

        let isSelectMode = false;
        let selectedMessageIds = new Set();

        function toggleSelectMode(forceState) {
            if (forceState !== undefined) {
                isSelectMode = forceState;
            } else {
                isSelectMode = !isSelectMode;
            }

            selectedMessageIds.clear();
            updateSelectionBar();

            const selectionBar = document.getElementById('selection-bar');

            if (isSelectMode) {
                if (selectionBar) selectionBar.classList.remove('hidden');
            } else {
                if (selectionBar) selectionBar.classList.add('hidden');
            }

            loadMessages(false);
        }

        function handleMessageSelectToggle(msgId) {
            msgId = parseInt(msgId);
            if (selectedMessageIds.has(msgId)) {
                selectedMessageIds.delete(msgId);
            } else {
                selectedMessageIds.add(msgId);
            }
            updateSelectionBar();
            const cb = document.querySelector(`.msg-select-cb[data-id="${msgId}"]`);
            if (cb) cb.checked = selectedMessageIds.has(msgId);
        }

        function selectAllMessages() {
            const allCbs = document.querySelectorAll('.msg-select-cb');
            if (selectedMessageIds.size === allCbs.length && allCbs.length > 0) {
                selectedMessageIds.clear();
                allCbs.forEach(cb => cb.checked = false);
            } else {
                allCbs.forEach(cb => {
                    const id = parseInt(cb.dataset.id);
                    selectedMessageIds.add(id);
                    cb.checked = true;
                });
            }
            updateSelectionBar();
        }

        function updateSelectionBar() {
            const label = document.getElementById('selected-count-label');
            const delBtn = document.getElementById('delete-selected-btn');
            if (label) label.innerText = `${selectedMessageIds.size} selected`;
            if (delBtn) delBtn.disabled = selectedMessageIds.size === 0;
        }

        async function deleteSelectedMessages() {
            if (selectedMessageIds.size === 0) return;
            const count = selectedMessageIds.size;
            if (!confirm(`Delete ${count} selected message(s)? This cannot be undone.`)) return;

            const ids = Array.from(selectedMessageIds);
            const btn = document.getElementById('delete-selected-btn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = `<i class="fas fa-spinner fa-spin text-xs"></i> Deleting...`;
            }

            try {
                const res = await fetch('/api/dashboard/messages', {
                    method: 'DELETE',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ ids: ids })
                });

                if (res.ok) {
                    selectedMessageIds.clear();
                    toggleSelectMode(false);
                    await fetchData(true);
                } else {
                    alert("Failed to delete messages");
                }
            } catch (err) {
                alert("Error deleting messages: " + err.message);
            } finally {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = `<i class="fas fa-trash text-[10px]"></i> <span>Delete</span>`;
                }
            }
        }

        async function deleteSingleMessage(msgId) {
            if (!confirm("Delete this message?")) return;
            try {
                const res = await fetch('/api/dashboard/messages', {
                    method: 'DELETE',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ ids: [msgId] })
                });
                if (res.ok) {
                    await fetchData(true);
                } else {
                    alert("Failed to delete message");
                }
            } catch (e) {
                alert("Error: " + e.message);
            }
        }

        async function deleteCurrentChat() {
            if (!currentPhone) return;
            await deleteChatByPhone(currentPhone, currentContactName);
        }

        async function deleteChatByPhone(phone, name) {
            if (!confirm(`Delete all messages and chat history for ${name || phone}? This cannot be undone.`)) return;
            try {
                const res = await fetch(`/api/dashboard/conversation?phone=${encodeURIComponent(phone)}`, {
                    method: 'DELETE'
                });
                if (res.ok) {
                    if (currentPhone === phone) {
                        currentPhone = null;
                        document.getElementById('messages-container').innerHTML = `
                            <div class="h-full flex flex-col items-center justify-center text-center p-6 text-slate-400">
                                <div class="w-14 h-14 rounded-2xl bg-white flex items-center justify-center text-emerald-500 text-2xl mb-2.5 shadow-sm border border-slate-200">
                                    <i class="fab fa-whatsapp"></i>
                                </div>
                                <h3 class="text-sm font-bold text-slate-700">Growhaz Support Inbox</h3>
                                <p class="text-xs text-slate-500 max-w-sm mt-1">Select a customer or type below to test chatting with the AI Support Bot.</p>
                            </div>
                        `;
                        const menuBtn = document.getElementById('chat-actions-menu-btn');
                        if (menuBtn) menuBtn.classList.add('hidden');
                        closeChatActionsMenu();
                        showMobileList();
                    }
                    await fetchData(true);
                } else {
                    alert("Failed to delete conversation");
                }
            } catch (e) {
                alert("Error: " + e.message);
            }
        }

        async function clearAllData() {
            if (!confirm("Clear ALL chat history and logs?")) return;
            await fetch('/api/dashboard/clear', { method: 'DELETE' });
            currentPhone = null;
            fetchData(true);
        }

        let currentInboxFilter = 'all'; // 'all' or 'free_window'

        function setInboxFilter(filter) {
            currentInboxFilter = filter;
            const btnAll = document.getElementById('filter-btn-all');
            const btnFree = document.getElementById('filter-btn-free-window');
            const banner = document.getElementById('free-promo-filter-banner');

            if (filter === 'free_window') {
                if (btnFree) btnFree.className = 'flex-1 py-1.5 px-2 rounded-xl bg-emerald-600 text-white font-extrabold border border-emerald-600 text-center transition flex items-center justify-center space-x-1.5 shadow-xs';
                if (btnAll) btnAll.className = 'flex-1 py-1.5 px-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold border border-slate-200 text-center transition flex items-center justify-center space-x-1';
                banner?.classList.remove('hidden');
            } else {
                if (btnAll) btnAll.className = 'flex-1 py-1.5 px-2 rounded-xl bg-emerald-50 text-emerald-800 font-extrabold border border-emerald-200 text-center transition flex items-center justify-center space-x-1 shadow-xs';
                if (btnFree) btnFree.className = 'flex-1 py-1.5 px-2 rounded-xl bg-slate-100 hover:bg-emerald-50 text-slate-600 hover:text-emerald-700 font-bold border border-slate-200 text-center transition flex items-center justify-center space-x-1.5';
                banner?.classList.add('hidden');
            }
            filterConversations();
        }

        function updateStageFilterCounts() {
            const sel = document.getElementById('inbox-stage-filter-select');
            if (!sel) return;
            const convs = allConversations || [];
            const labels = {
                all: 'All Stages',
                lead: '🔵 Lead (New Inquiry)',
                pending_approval: '🟡 Approval (Pending)',
                waiting_designer: '🟠 Wait Designer',
                designing: '🎨 Designing & Approval',
                production: '🖨️ Production (Printing)',
                accounts: '💳 Accounts (Billing)',
                dispatch: '🚚 Dispatch (Delivery)',
                completed: '✅ Done (Completed)'
            };
            const counts = { all: convs.length, lead: 0, pending_approval: 0, waiting_designer: 0, designing: 0, production: 0, accounts: 0, dispatch: 0, completed: 0 };
            convs.forEach(c => {
                const ord = c.active_order;
                if (!ord || ord.stage === 'lead') { counts.lead++; return; }
                if (ord.stage === 'designing' || ord.stage === 'design_approval_sent') { counts.designing++; return; }
                if (counts[ord.stage] !== undefined) counts[ord.stage]++;
            });
            Array.from(sel.options).forEach(opt => {
                if (labels[opt.value]) {
                    opt.textContent = `${labels[opt.value]} (${counts[opt.value] || 0})`;
                }
            });
        }

        function setStageFilter(stage) {
            currentStageFilter = stage || 'all';
            const sel = document.getElementById('inbox-stage-filter-select');
            if (sel && sel.value !== currentStageFilter) {
                sel.value = currentStageFilter;
            }
            filterConversations();
        }

        function clearInboxSearch() {
            const inp = document.getElementById('search-input');
            if (inp) {
                inp.value = '';
                inp.focus();
            }
            filterConversations();
        }

        function filterConversations() {
            const rawQ = (document.getElementById('search-input')?.value || '').trim();
            const q = rawQ.toLowerCase();
            const clrBtn = document.getElementById('inbox-search-clear-btn');
            if (clrBtn) {
                clrBtn.classList.toggle('hidden', q.length === 0);
            }
            let filtered = allConversations || [];

            // Filter by 24-Hour Free Window if selected
            if (currentInboxFilter === 'free_window') {
                filtered = filtered.filter(c => c.free_window_active === true);
            }

            // Filter by Order Process Stage if selected (Sales / Superadmin)
            if (currentStageFilter && currentStageFilter !== 'all') {
                filtered = filtered.filter(c => {
                    const ord = c.active_order;
                    if (currentStageFilter === 'lead') return !ord || ord.stage === 'lead';
                    if (currentStageFilter === 'designing') return ord && (ord.stage === 'designing' || ord.stage === 'design_approval_sent');
                    return ord && ord.stage === currentStageFilter;
                });
            }

            if (q) {
                filtered = filtered.filter(c => {
                    const ord = c.active_order || {};
                    const stLabel = (ord.stage_meta && ord.stage_meta.label) ? ord.stage_meta.label : '';
                    const haystack = [
                        c.phone_number,
                        c.sender_name,
                        c.last_message,
                        c.contact_tags,
                        c.process_tag && c.process_tag.assigned_to_name,
                        c.process_tag && c.process_tag.stage_label,
                        ord.order_code,
                        ord.customer_name,
                        ord.title,
                        ord.service_type,
                        ord.requirements,
                        ord.invoice_number,
                        ord.dispatch_tracking,
                        ord.stage,
                        stLabel,
                        ord.current_assignee_name
                    ].filter(Boolean).join(' ').toLowerCase();
                    return haystack.includes(q);
                });
            }
            renderConversations(filtered);
        }

        function formatFreeWindowCountdown(seconds) {
            if (!seconds || seconds <= 0) return 'Expired';
            const h = Math.floor(seconds / 3600);
            const m = Math.floor((seconds % 3600) / 60);
            const s = Math.floor(seconds % 60);
            if (h > 0) {
                return `${h}h ${m}m left`;
            }
            return `${m}m ${s}s left`;
        }

        function updateActiveFreeWindowUI(conv) {
            const banner = document.getElementById('chat-free-window-banner');
            const timerText = document.getElementById('banner-countdown-timer');
            const badge = document.getElementById('active-free-window-badge');
            const promoBtn = document.getElementById('active-promo-btn');

            if (conv && conv.free_window_active && conv.free_window_remaining_seconds > 0) {
                const timeLeft = formatFreeWindowCountdown(conv.free_window_remaining_seconds);
                if (banner) banner.classList.remove('hidden');
                if (timerText) timerText.innerText = timeLeft;
                if (badge) {
                    badge.classList.remove('hidden');
                    badge.className = 'text-[10px] px-2 py-0.5 rounded-full font-extrabold flex items-center space-x-1 border bg-emerald-100 text-emerald-800 border-emerald-300';
                    badge.innerHTML = `<span>🟢 Free Window (${timeLeft}) • ₹0 Free</span>`;
                }
                if (promoBtn) promoBtn.classList.remove('hidden');
            } else if (conv) {
                if (banner) banner.classList.add('hidden');
                if (badge) {
                    badge.classList.remove('hidden');
                    badge.className = 'text-[10px] px-2 py-0.5 rounded-full font-semibold flex items-center space-x-1 border bg-slate-100 text-slate-500 border-slate-200';
                    badge.innerHTML = `<span>🔴 Window Expired</span>`;
                }
                if (promoBtn) promoBtn.classList.add('hidden');
            } else {
                if (banner) banner.classList.add('hidden');
                if (badge) badge.classList.add('hidden');
                if (promoBtn) promoBtn.classList.add('hidden');
            }
        }

        function blastPromoToAllFreeWindows() {
            const activeEligible = (allConversations || []).filter(c => c.free_window_active && c.phone_number);
            if (activeEligible.length === 0) {
                alert('No customers currently have an active 24-hour free window.');
                return;
            }
            // Switch to bulk broadcast tab & Quick Static mode so numbers input is visible
            switchTab('broadcast');
            if (typeof switchCampaignMode === 'function') switchCampaignMode('static');
            const metaSel = document.getElementById('broadcast-meta-template-select');
            if (metaSel) metaSel.value = '';
            // Put numbers in textarea
            const input = document.getElementById('broadcast-numbers-input');
            if (input) {
                input.value = activeEligible.map(c => c.phone_number).join('\n');
                handleBroadcastNumbersInput();
            }
            // Pre-fill a high-converting promo message
            const msgInput = document.getElementById('broadcast-message-input');
            if (msgInput && !msgInput.value.trim()) {
                msgInput.value = "Namaste! 🙏 Special printing offer from printingtask: Get HD Flex Banners, 350 GSM Matte Visiting Cards & Custom Wedding Cards at best wholesale rates in Betul. Reply here with your requirement for an instant quote! 🖨️";
            }
        }

        function formatTime(isoStr) {
            if (!isoStr || isoStr === 'undefined' || isoStr === 'null' || typeof isoStr !== 'string') return '';
            try {
                const clean = isoStr.trim().replace(' ', 'T');
                const d = new Date(clean.includes('Z') || clean.includes('+') ? clean : clean + 'Z');
                return isNaN(d.getTime()) ? '' : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
            } catch { return ''; }
        }

        function getInitials(name) {
            if (!name) return 'WA';
            const parts = name.trim().split(/[\s+]+/);
            if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
            return name.slice(0, 2).toUpperCase();
        }

        const colors = ['bg-emerald-600', 'bg-blue-600', 'bg-indigo-600', 'bg-purple-600', 'bg-teal-600', 'bg-amber-600', 'bg-rose-600'];
        function getAvatarColor(str) {
            if (!str) return colors[0];
            let hash = 0;
            for (let i = 0; i < str.length; i++) hash = str.charCodeAt(i) + ((hash << 5) - hash);
            return colors[Math.abs(hash) % colors.length];
        }

        function escapeHtml(str) {
            if (!str) return '';
            return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
        }

        // ==================== AI PERSONALIZED CAMPAIGN ENGINE ====================
        let currentCampaignMode = 'ai';
        let campaignLeads = [];
        let campaignRawTable = null;

        const CAMPAIGN_PRESET_GOALS = {
            security: "Offer high-quality HD Flex Banners, Star Flex, Vinyl Stickers, and Glow Sign Boards with fast same-day printing and custom design by printingtask.",
            booking: "Offer 350 GSM Matte/Glossy Visiting Cards, Letterheads, Bill Books, and Rubber Stamps for local shops, doctors, and offices in Betul.",
            bakery: "Introduce printingtask designer Wedding Cards (Shadi Cards), invitation boxes, and festive printing packages with custom paper samples.",
            salon: "Offer bulk Pamphlets, Flyers, Brochures, and Menu Cards at wholesale printing rates for local businesses and coaching institutes.",
            custom: ""
        };

        function switchCampaignMode(mode) {
            currentCampaignMode = mode;
            const tabAi = document.getElementById('campaign-tab-ai');
            const tabStatic = document.getElementById('campaign-tab-static');
            const panelAi = document.getElementById('panel-campaign-ai');
            const panelStatic = document.getElementById('panel-campaign-static');

            if (mode === 'ai') {
                if (tabAi) {
                    tabAi.className = 'px-2.5 sm:px-3.5 py-2 sm:py-1.5 rounded-xl bg-gradient-to-r from-indigo-600 to-emerald-600 text-white shadow-xs transition flex items-center justify-center text-center space-x-1.5 sm:space-x-2';
                }
                if (tabStatic) {
                    tabStatic.className = 'px-2.5 sm:px-3.5 py-2 sm:py-1.5 rounded-xl text-slate-600 hover:text-slate-900 transition flex items-center justify-center text-center space-x-1.5';
                }
                if (panelAi) panelAi.classList.remove('hidden');
                if (panelStatic) panelStatic.classList.add('hidden');
            } else {
                if (tabAi) {
                    tabAi.className = 'px-2.5 sm:px-3.5 py-2 sm:py-1.5 rounded-xl text-slate-600 hover:text-slate-900 transition flex items-center justify-center text-center space-x-1.5 sm:space-x-2';
                }
                if (tabStatic) {
                    tabStatic.className = 'px-2.5 sm:px-3.5 py-2 sm:py-1.5 rounded-xl bg-slate-800 text-white shadow-xs transition flex items-center justify-center text-center space-x-1.5';
                }
                if (panelAi) panelAi.classList.add('hidden');
                if (panelStatic) panelStatic.classList.remove('hidden');
            }
        }

        function initCampaignDefaults() {
            const goalInput = document.getElementById('campaign-goal-input');
            const presetSelect = document.getElementById('campaign-preset-select');
            if (goalInput && !goalInput.value.trim()) {
                const val = presetSelect ? presetSelect.value : 'security';
                goalInput.value = CAMPAIGN_PRESET_GOALS[val] || CAMPAIGN_PRESET_GOALS.security;
            }
        }

        function handleCampaignPresetChange() {
            const presetSelect = document.getElementById('campaign-preset-select');
            const goalInput = document.getElementById('campaign-goal-input');
            if (!presetSelect || !goalInput) return;
            const val = presetSelect.value;
            if (val === 'custom') {
                goalInput.value = '';
                goalInput.placeholder = 'Type your custom campaign pitch, offer details, and value proposition here...';
                goalInput.focus();
            } else {
                goalInput.value = CAMPAIGN_PRESET_GOALS[val] || '';
            }
        }

        function toggleCampaignPasteBox() {
            const el = document.getElementById('campaign-paste-container');
            if (el) el.classList.toggle('hidden');
        }

        const EXCLUDED_PHONE_HEADERS = new Set([
            'leadid', 'id', 'srno', 'sno', 'serialno', 'serialnumber',
            'pincode', 'pin', 'zip', 'zipcode', 'postalcode',
            'gst', 'gstno', 'gstin', 'gstnumber', 'pan', 'panno',
            'rating', 'ratings', 'reviews', 'reviewcount',
            'lat', 'lng', 'latitude', 'longitude',
            'date', 'createdat', 'updatedat', 'price', 'amount',
            'outreachstatus', 'verificationstatus', 'status', 'source',
            'orderid', 'invoice', 'invoiceno', 'rollno', 'regno'
        ]);

        function cleanRawPhoneString(rawValue) {
            if (rawValue === null || rawValue === undefined) return '';
            return String(rawValue)
                .replace(/[\u200B-\u200F\u202A-\u202E\uFEFF]/g, '')
                .replace(/\u00A0/g, ' ')
                .replace(/[\u0966-\u096F]/g, ch => String(ch.charCodeAt(0) - 0x0966))
                .trim();
        }

        function hasTruncatedScientificPhone(rawValue) {
            const s = cleanRawPhoneString(rawValue);
            const m = s.match(/^\+?(\d+)(?:\.(\d+))?[eE]\+?(\d+)$/);
            if (!m) return false;
            const exp = parseInt(m[3], 10);
            if (exp < 9 || exp > 14) return false;
            const sigDigits = (m[1] + (m[2] || '')).replace(/^0+/, '').length;
            return sigDigits < 10;
        }

        function normalizePhoneDigits(digits, strict = false, explicitIntl = false) {
            if (!digits || /^0+$/.test(digits)) return '';
            let d = digits;
            if (d.startsWith('00') && d.length >= 12 && d.length <= 17) {
                d = d.slice(2);
            }
            if (d.length === 13 && d.startsWith('091') && /^[6-9]/.test(d[3])) {
                return d.slice(1);
            }
            if (d.length === 11 && d.startsWith('0') && /^[6-9]/.test(d[1])) {
                return '91' + d.slice(1);
            }
            if (d.length === 10) {
                if (/^[6-9]/.test(d)) return '91' + d;
                return !strict ? ('91' + d) : '';
            }
            if (d.length === 12 && d.startsWith('91') && /^[6-9]/.test(d[2])) {
                return d;
            }
            if (d.length >= 11 && d.length <= 15) {
                if (!strict || explicitIntl) return d;
                return '';
            }
            return '';
        }

        function extractPhoneNumber(rawValue, options = {}) {
            const strict = Boolean(options.strict);
            let s = cleanRawPhoneString(rawValue);
            if (!s) return '';

            // Skip ISO dates (YYYY-MM-DD / YYYY/MM/DD)
            if (/^\d{4}[-/]\d{1,2}[-/]\d{1,2}(?:[T\s].*)?$/.test(s)) return '';

            // Strip trailing decimal zeros from Excel/pandas floats (e.g. 9826112345.0)
            if (/^\+?\d+\.0+$/.test(s)) {
                s = s.replace(/\.0+$/, '');
            }

            // Handle scientific notation (e.g. 9.18815081605E+11 vs truncated 9.18815E+11)
            const sciMatch = s.match(/^\+?(\d+)(?:\.(\d+))?[eE]\+?(\d+)$/);
            if (sciMatch) {
                if (hasTruncatedScientificPhone(s)) return '';
                const exp = parseInt(sciMatch[3], 10);
                if (exp >= 9 && exp <= 14) {
                    const numDigits = String(Math.round(Number(s)));
                    return normalizePhoneDigits(numDigits, strict, s.startsWith('+'));
                }
                return '';
            }

            // Check WhatsApp / tel URLs first
            const urlPatterns = [
                /wa\.me\/(\+?\d{10,15})/i,
                /[?&]phone=(\+?\d{10,15})/i,
                /tel:(\+?[\d\s\-().]{10,20})/i
            ];
            for (const pat of urlPatterns) {
                const m = s.match(pat);
                if (m && m[1]) {
                    const rawUrlPhone = m[1].trim();
                    const urlDigits = rawUrlPhone.replace(/[^0-9]/g, '');
                    const normUrl = normalizePhoneDigits(urlDigits, false, rawUrlPhone.startsWith('+') || rawUrlPhone.startsWith('00'));
                    if (normUrl) return normUrl;
                }
            }

            const candidates = [];
            const addCandidate = (rawMatch) => {
                if (!rawMatch) return;
                const trimmed = rawMatch.trim();
                const explicitIntl = trimmed.startsWith('+') || trimmed.startsWith('00');
                const digits = trimmed.replace(/[^0-9]/g, '');
                const normalized = normalizePhoneDigits(digits, strict, explicitIntl);
                if (!normalized) return;

                const isStdLandlinePattern = /^0\d{2,4}[\s\-.]\d{6,8}$/.test(trimmed);
                const isIndianMobile = /^91[6-9]\d{9}$/.test(normalized);
                let score = 2;
                if (isIndianMobile && !isStdLandlinePattern && !trimmed.startsWith('0')) {
                    score = 4;
                } else if (isIndianMobile && !isStdLandlinePattern) {
                    score = 3;
                } else if (isStdLandlinePattern) {
                    score = 1;
                }
                candidates.push({ normalized, score });
            };

            if (!strict) {
                const segments = s.split(/[/,;|&\n]+|\bor\b/i);
                for (let seg of segments) {
                    seg = seg.trim();
                    if (!seg) continue;
                    if (/^\+?\d+\.0+$/.test(seg)) seg = seg.replace(/\.0+$/, '');

                    const phoneRegex = /(?:\(?\+?\d{1,3}\)?[\s\-.]?)?(?:\(0?\d{2,5}\)[\s\-.]?|0)?\d(?:[\s\-().]?\d){8,14}/g;
                    let foundInSeg = false;
                    let m;
                    while ((m = phoneRegex.exec(seg)) !== null) {
                        foundInSeg = true;
                        addCandidate(m[0]);
                    }

                    if (!foundInSeg) {
                        const strippedLabels = seg.replace(/\b(?:ph|phone|mob|mobile|tel|wa|whatsapp|call|no|num|ext|fax|office|shop|home)\b/gi, '');
                        if (!/[a-zA-Z]/.test(strippedLabels)) {
                            const segDigits = seg.replace(/[^0-9]/g, '');
                            if (segDigits.length >= 10 && segDigits.length <= 15) {
                                addCandidate(seg);
                            }
                        }
                    }
                }
            } else {
                const strictIndianRegex = /(?:^|[^0-9A-Za-z])((?:\(?\+?91\)?[\s\-.]*|0091[\s\-.]*|0)?[6-9](?:[\s\-.]?\d){9})(?![0-9A-Za-z])/g;
                let m;
                while ((m = strictIndianRegex.exec(s)) !== null) {
                    addCandidate(m[1]);
                }

                const strictIntlRegex = /(?:^|[^0-9A-Za-z])(\+[1-9]\d{0,2}[\s\-().]?\d(?:[\s\-().]?\d){8,13})(?![0-9A-Za-z])/g;
                while ((m = strictIntlRegex.exec(s)) !== null) {
                    addCandidate(m[1]);
                }
            }

            if (candidates.length === 0) return '';
            candidates.sort((a, b) => b.score - a.score);
            return candidates[0].normalized;
        }

        function normalizeCsvHeader(h) {
            return String(h || '').replace(/^\uFEFF/, '').toLowerCase().replace(/[^a-z0-9]/g, '');
        }

        function isExcludedPhoneHeader(norm) {
            if (!norm) return false;
            if (EXCLUDED_PHONE_HEADERS.has(norm)) return true;
            return norm.includes('aadhaar') || norm.includes('aadhar') || norm.includes('gstin') || norm.includes('pincode') || norm.includes('zipcode');
        }

        function getPhoneHeaderScore(norm) {
            if (!norm || isExcludedPhoneHeader(norm)) return norm ? -100 : 0;
            const strongKeywords = ['whatsapp', 'wano', 'wanumber', 'phone', 'mobile', 'contactnumber', 'contactno', 'contactnum', 'telephone', 'cell', 'phno', 'mobno', 'phnum', 'mobnum', 'phonenum', 'mobilenum', 'phoneno', 'mobileno'];
            if (norm === 'mob' || norm === 'ph' || norm === 'tel' || strongKeywords.some(k => norm.includes(k))) {
                return 100;
            }
            if (norm.includes('contact') && !norm.includes('person') && !norm.includes('name') && !norm.includes('email') && !norm.includes('status') && !norm.includes('date')) {
                return 70;
            }
            if (norm.includes('number') || norm === 'num' || norm.includes('call')) {
                return 70;
            }
            if (norm.endsWith('no') && norm.length >= 4) {
                return 60;
            }
            return 0;
        }

        function isKnownCsvHeaderRow(cells) {
            if (!cells || cells.length === 0) return false;
            if (cells.some(c => extractPhoneNumber(c, { strict: true }))) return false;
            const knownTokens = ['business', 'name', 'company', 'client', 'shop', 'store', 'category', 'industry', 'type', 'area', 'locality', 'city', 'address', 'location', 'phone', 'mobile', 'contact', 'whatsapp', 'tel', 'mob', 'number', 'email', 'source', 'status', 'leadid', 'srno', 'website', 'firm', 'merchant', 'outlet'];
            let hits = 0;
            for (const c of cells) {
                const norm = normalizeCsvHeader(c);
                if (norm && norm.length <= 30 && knownTokens.some(t => norm.includes(t))) {
                    hits++;
                }
            }
            return hits >= 2;
        }

        function detectCampaignColumns(rawHeaders, dataRows) {
            const normHeaders = rawHeaders.map(normalizeCsvHeader);
            const colCount = rawHeaders.length;
            const sampleRows = dataRows.slice(0, 100);
            const headerPhoneScores = normHeaders.map(getPhoneHeaderScore);
            const phoneCounts = new Array(colCount).fill(0);
            let scientificWarningCount = 0;

            for (let colIdx = 0; colIdx < colCount; colIdx++) {
                if (headerPhoneScores[colIdx] < 0) continue;
                const isHeaderPhone = headerPhoneScores[colIdx] >= 60;
                const strictScan = !isHeaderPhone;
                let hasWhatsappLink = false;

                for (const row of sampleRows) {
                    const cell = row[colIdx] || '';
                    if (!cell) continue;
                    const lowerCell = String(cell).toLowerCase();
                    if (lowerCell.includes('wa.me/') || lowerCell.includes('whatsapp.com/')) {
                        hasWhatsappLink = true;
                    }
                    if (hasTruncatedScientificPhone(cell)) {
                        const rawCleaned = cleanRawPhoneString(cell);
                        if (isHeaderPhone || /^\+?9\.1/.test(rawCleaned)) {
                            scientificWarningCount++;
                        }
                    }
                    if (extractPhoneNumber(cell, { strict: strictScan })) {
                        phoneCounts[colIdx]++;
                    }
                }

                if (hasWhatsappLink) {
                    headerPhoneScores[colIdx] += 30;
                }
            }

            // Pick best Phone column using header score + actual valid-phone data voting
            let phoneIdx = -1;
            let bestPhoneScore = 0;
            for (let colIdx = 0; colIdx < colCount; colIdx++) {
                if (headerPhoneScores[colIdx] < 0) continue;
                const dataScore = phoneCounts[colIdx] > 0 ? (1000 + phoneCounts[colIdx] * 10) : 0;
                const totalScore = headerPhoneScores[colIdx] + dataScore;
                if (totalScore > bestPhoneScore) {
                    bestPhoneScore = totalScore;
                    phoneIdx = colIdx;
                }
            }

            const findHeaderByKeywords = (orderedKeywords, rejectSubstrings = []) => {
                for (const kw of orderedKeywords) {
                    const idx = normHeaders.findIndex((h, i) =>
                        h && i !== phoneIdx && h.includes(kw) && !rejectSubstrings.some(r => h.includes(r))
                    );
                    if (idx !== -1) return idx;
                }
                return -1;
            };

            let nameIdx = findHeaderByKeywords(
                ['businessname', 'shopname', 'storename', 'companyname', 'clientname', 'customername', 'outletname', 'firmname', 'organization', 'merchant', 'title', 'business', 'company', 'client', 'fullname', 'ownername', 'owner', 'name'],
                ['filename', 'username', 'columnname', 'categoryname', 'areaname', 'cityname']
            );
            if (nameIdx === -1) {
                nameIdx = normHeaders.findIndex((h, colIdx) => {
                    if (colIdx === phoneIdx || isExcludedPhoneHeader(h)) return false;
                    return sampleRows.some(r => {
                        const v = (r[colIdx] || '').trim();
                        return v && !/^\d+$/.test(v) && !extractPhoneNumber(v, { strict: true });
                    });
                });
            }

            const categoryIdx = findHeaderByKeywords(
                ['businesscategory', 'category', 'industry', 'businesstype', 'segment', 'niche', 'sector', 'subcategory', 'vertical', 'profession', 'service', 'type']
            );
            const areaIdx = findHeaderByKeywords(
                ['areaorlocality', 'locality', 'area', 'fulladdress', 'address', 'location', 'city', 'town', 'place', 'market', 'ward', 'district', 'state', 'region', 'street', 'neighborhood', 'neighbourhood']
            );
            const websiteIdx = findHeaderByKeywords(
                ['websiteorsociallink', 'website', 'websiteurl', 'url', 'site', 'sociallink', 'domain', 'weblink']
            );

            return {
                mapping: {
                    phone: phoneIdx >= 0 ? phoneIdx : 'auto',
                    name: nameIdx,
                    category: categoryIdx,
                    area: areaIdx,
                    website: websiteIdx
                },
                phoneCounts,
                headerPhoneScores,
                scientificWarningCount
            };
        }

        function buildCampaignLeadsFromRawTable(rawTable, preserveMessages = false) {
            if (!rawTable || !Array.isArray(rawTable.rows)) return [];
            const { mapping, rows, phoneCounts, headerPhoneScores } = rawTable;
            const prevById = new Map();
            if (preserveMessages && Array.isArray(campaignLeads)) {
                campaignLeads.forEach(l => prevById.set(l.id, l));
            }

            const populatedPhoneCols = [];
            for (let c = 0; c < rawTable.headers.length; c++) {
                if (c === mapping.phone) continue;
                if ((phoneCounts && phoneCounts[c] > 0) || (headerPhoneScores && headerPhoneScores[c] >= 60)) {
                    populatedPhoneCols.push(c);
                }
            }

            return rows.map((row, idx) => {
                const rowNum = idx + 1;
                const rawName = (mapping.name >= 0 ? row[mapping.name] : '') || '';
                const rawCategory = (mapping.category >= 0 ? row[mapping.category] : '') || '';
                const rawArea = (mapping.area >= 0 ? row[mapping.area] : '') || '';
                const rawWebsite = (typeof mapping.website === 'number' && mapping.website >= 0 ? row[mapping.website] : '') || '';

                let phone = '';
                if (mapping.phone !== 'auto' && typeof mapping.phone === 'number' && mapping.phone >= 0) {
                    phone = extractPhoneNumber(row[mapping.phone] || '', { strict: false });
                }
                if (!phone) {
                    for (const colIdx of populatedPhoneCols) {
                        const isExplicitPhoneCol = headerPhoneScores && headerPhoneScores[colIdx] >= 60;
                        phone = extractPhoneNumber(row[colIdx] || '', { strict: !isExplicitPhoneCol });
                        if (phone) break;
                    }
                }
                if (!phone) {
                    for (let colIdx = 0; colIdx < row.length; colIdx++) {
                        if (colIdx === mapping.phone || isExcludedPhoneHeader(normalizeCsvHeader(rawTable.headers[colIdx]))) continue;
                        phone = extractPhoneNumber(row[colIdx] || '', { strict: true });
                        if (phone) break;
                    }
                }

                const prev = prevById.get(rowNum);
                return {
                    id: rowNum,
                    business_name: rawName.trim(),
                    category: rawCategory.trim() || 'Business',
                    area: rawArea.trim(),
                    website: rawWebsite.trim(),
                    phone: phone,
                    personalized_message: prev ? prev.personalized_message : '',
                    selected: prev ? prev.selected : true,
                    status: prev ? prev.status : 'ready'
                };
            });
        }

        function parseCSVToObjects(text, sourceName = 'CSV') {
            campaignRawTable = null;
            if (!text || !text.trim()) return [];
            const cleanText = String(text).replace(/^\uFEFF/, '');

            const lines = [];
            let curLine = '';
            let inQuotes = false;
            for (let i = 0; i < cleanText.length; i++) {
                const char = cleanText[i];
                if (char === '"') {
                    inQuotes = !inQuotes;
                    curLine += char;
                } else if ((char === '\n' || char === '\r') && !inQuotes) {
                    if (char === '\r' && cleanText[i + 1] === '\n') i++;
                    if (curLine.trim()) lines.push(curLine);
                    curLine = '';
                } else {
                    curLine += char;
                }
            }
            if (curLine.trim()) lines.push(curLine);
            if (lines.length === 0) return [];

            // Auto-detect delimiter across first 5 non-empty lines (outside quotes)
            const sampleLines = lines.slice(0, Math.min(5, lines.length));
            let commaCount = 0;
            let semiCount = 0;
            let tabCount = 0;
            for (const line of sampleLines) {
                let inside = false;
                for (let i = 0; i < line.length; i++) {
                    const c = line[i];
                    if (c === '"') inside = !inside;
                    else if (!inside) {
                        if (c === ',') commaCount++;
                        else if (c === ';') semiCount++;
                        else if (c === '\t') tabCount++;
                    }
                }
            }
            let delimiter = ',';
            if (tabCount > 0 && tabCount >= commaCount && tabCount >= semiCount) {
                delimiter = '\t';
            } else if (semiCount > 0 && semiCount > commaCount && semiCount >= sampleLines.length) {
                delimiter = ';';
            }

            function parseCSVLine(line, sep) {
                const cells = [];
                let curCell = '';
                let inside = false;
                for (let i = 0; i < line.length; i++) {
                    const c = line[i];
                    if (c === '"') {
                        if (inside && line[i + 1] === '"') {
                            curCell += '"';
                            i++;
                        } else {
                            inside = !inside;
                        }
                    } else if (c === sep && !inside) {
                        cells.push(curCell.trim());
                        curCell = '';
                    } else {
                        curCell += c;
                    }
                }
                cells.push(curCell.trim());
                return cells;
            }

            const parsedGrid = lines
                .map(l => parseCSVLine(l, delimiter))
                .filter(cells => cells && cells.some(c => c !== ''));
            if (parsedGrid.length === 0) return [];

            // Detect header row vs banner row vs headerless table
            let headerIdx = 0;
            let isHeaderless = false;
            const row0IsHeader = isKnownCsvHeaderRow(parsedGrid[0]);
            const row0NonEmpty = parsedGrid[0].filter(Boolean).length;

            if (!row0IsHeader || row0NonEmpty <= 1) {
                let foundHeaderIdx = -1;
                for (let i = 1; i < Math.min(4, parsedGrid.length); i++) {
                    if (isKnownCsvHeaderRow(parsedGrid[i])) {
                        foundHeaderIdx = i;
                        break;
                    }
                }
                if (foundHeaderIdx !== -1) {
                    headerIdx = foundHeaderIdx;
                } else if (!row0IsHeader && parsedGrid[0].some(c => extractPhoneNumber(c, { strict: true }))) {
                    isHeaderless = true;
                }
            }

            let rawHeaders;
            let dataRows;
            if (isHeaderless) {
                const maxCols = parsedGrid.reduce((m, r) => Math.max(m, r.length), 0);
                rawHeaders = Array.from({ length: maxCols }, (_, i) => `Column ${i + 1}`);
                dataRows = parsedGrid;
            } else {
                if (parsedGrid.length <= headerIdx + 1) return [];
                rawHeaders = [...parsedGrid[headerIdx]];
                dataRows = parsedGrid.slice(headerIdx + 1);
                const maxCols = dataRows.reduce((m, r) => Math.max(m, r.length), rawHeaders.length);
                while (rawHeaders.length < maxCols) {
                    rawHeaders.push(`Column ${rawHeaders.length + 1}`);
                }
            }

            const detected = detectCampaignColumns(rawHeaders, dataRows);
            campaignRawTable = {
                headers: rawHeaders,
                rows: dataRows,
                mapping: detected.mapping,
                phoneCounts: detected.phoneCounts,
                headerPhoneScores: detected.headerPhoneScores,
                scientificWarningCount: detected.scientificWarningCount,
                sourceName: sourceName
            };

            return buildCampaignLeadsFromRawTable(campaignRawTable, false);
        }

        function renderCampaignCsvMapper() {
            const box = document.getElementById('campaign-csv-mapper');
            if (!box) return;
            if (!campaignRawTable || !campaignRawTable.headers || campaignRawTable.headers.length === 0) {
                box.classList.add('hidden');
                return;
            }

            box.classList.remove('hidden');
            const summaryEl = document.getElementById('campaign-csv-summary');
            const validCount = campaignLeads.filter(l => l.phone && l.phone.length >= 10).length;
            const totalCount = campaignLeads.length;

            if (summaryEl) {
                if (validCount > 0) {
                    summaryEl.className = 'text-[11px] font-bold px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 flex items-center gap-1.5';
                    summaryEl.innerHTML = `<i class="fas fa-check-circle text-emerald-600"></i> <span>Detected <b>${validCount}</b> of <b>${totalCount}</b> valid phone numbers</span>`;
                } else {
                    summaryEl.className = 'text-[11px] font-bold px-2.5 py-1.5 rounded-lg bg-amber-50 text-amber-900 border border-amber-200 flex items-start gap-1.5';
                    if (campaignRawTable.scientificWarningCount > 0) {
                        summaryEl.innerHTML = `<i class="fas fa-triangle-exclamation text-amber-600 mt-0.5"></i> <span>0 valid numbers: detected ${campaignRawTable.scientificWarningCount} Excel-truncated number(s) like <code>9.18815E+11</code> (last digits lost). Format Phone column as Text/Number in Excel and re-export CSV.</span>`;
                    } else {
                        summaryEl.innerHTML = `<i class="fas fa-triangle-exclamation text-amber-600 mt-0.5"></i> <span>0 phone numbers found in CSV columns. Select the right <b>Phone Column</b> below or click <b>Quick-Fill Test Phone</b>.</span>`;
                    }
                }
            }

            const fillSelect = (id, selectedVal, includeAutoOption) => {
                const sel = document.getElementById(id);
                if (!sel) return;
                let opts = '';
                if (includeAutoOption) {
                    opts += `<option value="auto">Auto-Scan All Columns</option>`;
                } else {
                    opts += `<option value="-1">(None / Default)</option>`;
                }
                campaignRawTable.headers.forEach((h, idx) => {
                    const count = campaignRawTable.phoneCounts ? (campaignRawTable.phoneCounts[idx] || 0) : 0;
                    const countTag = (id === 'campaign-map-phone' && count > 0) ? ` (${count} phones)` : '';
                    opts += `<option value="${idx}">${escapeHtml(h || `Column ${idx + 1}`)}${countTag}</option>`;
                });
                sel.innerHTML = opts;
                sel.value = String(selectedVal);
            };

            fillSelect('campaign-map-phone', campaignRawTable.mapping.phone, true);
            fillSelect('campaign-map-name', campaignRawTable.mapping.name, false);
            fillSelect('campaign-map-category', campaignRawTable.mapping.category, false);
            fillSelect('campaign-map-area', campaignRawTable.mapping.area, false);
        }

        function applyCampaignColumnMapping() {
            if (!campaignRawTable) return;
            const phoneVal = document.getElementById('campaign-map-phone')?.value;
            const nameVal = document.getElementById('campaign-map-name')?.value;
            const catVal = document.getElementById('campaign-map-category')?.value;
            const areaVal = document.getElementById('campaign-map-area')?.value;

            campaignRawTable.mapping = {
                phone: phoneVal === 'auto' ? 'auto' : parseInt(phoneVal, 10),
                name: nameVal !== undefined ? parseInt(nameVal, 10) : campaignRawTable.mapping.name,
                category: catVal !== undefined ? parseInt(catVal, 10) : campaignRawTable.mapping.category,
                area: areaVal !== undefined ? parseInt(areaVal, 10) : campaignRawTable.mapping.area,
                website: campaignRawTable.mapping.website ?? -1
            };

            campaignLeads = buildCampaignLeadsFromRawTable(campaignRawTable, true);
            renderCampaignCsvMapper();
            renderCampaignLeadsTable();
        }

        async function loadSampleBetulLeads() {
            try {
                const res = await fetch('/static/sample_leads.csv');
                if (!res.ok) throw new Error('Sample CSV file not found on server');
                const text = await res.text();
                const parsed = parseCSVToObjects(text, 'sample_leads.csv');
                if (parsed.length === 0) throw new Error('Failed to parse sample CSV');
                campaignLeads = parsed;
                renderCampaignCsvMapper();
                renderCampaignLeadsTable();
                alert(`Loaded ${parsed.length} Betul businesses successfully! Next, review or edit the campaign goal and click "Generate AI Personalized Messages".`);
            } catch (err) {
                console.error("Error loading sample leads:", err);
                alert("Error loading sample CSV: " + err.message);
            }
        }

        function handleCampaignFileUpload(event) {
            const file = event?.target?.files?.[0] || (event instanceof File ? event : null);
            if (!file) return;
            if (event && event.target && 'value' in event.target) {
                event.target.value = '';
            }
            const reader = new FileReader();
            reader.onload = function(e) {
                try {
                    const text = e.target.result || '';
                    if (text.startsWith('PK\x03\x04')) {
                        alert('Excel (.xlsx) binary files cannot be read directly. Please use "Save As -> CSV (Comma delimited)" in Excel and upload the .csv file.');
                        return;
                    }
                    const parsed = parseCSVToObjects(text, file.name);
                    if (parsed.length === 0) {
                        alert('Could not find business rows in the file. Make sure your file is a valid CSV/TSV with columns like Business_Name, Category, Area, Phone.');
                        return;
                    }
                    campaignLeads = parsed;
                    renderCampaignCsvMapper();
                    renderCampaignLeadsTable();
                    const phoneCount = parsed.filter(l => l.phone && l.phone.length >= 10).length;
                    const missingCount = parsed.length - phoneCount;
                    if (phoneCount > 0) {
                        alert(`Loaded ${parsed.length} businesses from ${file.name}! Detected ${phoneCount} valid phone numbers (${missingCount} missing).`);
                    } else if (campaignRawTable && campaignRawTable.scientificWarningCount > 0) {
                        alert(`Loaded ${parsed.length} businesses from ${file.name}, but Excel truncated the phone numbers to scientific notation (e.g. 9.18815E+11). Please format the column as Text in Excel and re-export CSV.`);
                    } else {
                        alert(`Loaded ${parsed.length} businesses from ${file.name}, but 0 valid phone numbers were detected. Check the "CSV Column Mapping" dropdown above the table or click "Quick-Fill Test Phone".`);
                    }
                } catch (err) {
                    alert('Error parsing CSV file: ' + err.message);
                }
            };
            reader.readAsText(file);
        }

        function handleCampaignFileDrop(event) {
            event.preventDefault();
            const dropzone = document.getElementById('campaign-dropzone');
            if (dropzone) dropzone.classList.remove('border-emerald-500', 'bg-emerald-50/50');
            const file = event?.dataTransfer?.files?.[0];
            if (file) {
                handleCampaignFileUpload({ target: { files: [file] } });
            }
        }

        function handleCampaignPasteData() {
            const input = document.getElementById('campaign-paste-input');
            if (!input || !input.value.trim()) return;
            const parsed = parseCSVToObjects(input.value, 'Pasted Table');
            if (parsed.length === 0) {
                alert('Could not parse table data. Ensure rows contain columns like Business_Name, Category, Area, Phone.');
                return;
            }
            campaignLeads = parsed;
            renderCampaignCsvMapper();
            renderCampaignLeadsTable();
            toggleCampaignPasteBox();
            const phoneCount = parsed.filter(l => l.phone && l.phone.length >= 10).length;
            alert(`Parsed ${parsed.length} businesses from pasted data! Detected ${phoneCount} valid phone numbers.`);
        }

        function renderCampaignLeadsTable() {
            const tbody = document.getElementById('campaign-leads-tbody');
            const mobileBox = document.getElementById('campaign-leads-mobile');
            const badge = document.getElementById('campaign-leads-badge');
            const search = (document.getElementById('campaign-search-input')?.value || '').toLowerCase().trim();

            if (badge) badge.innerText = `${campaignLeads.length} leads loaded`;
            updateCampaignSelectionStats();

            if (!tbody && !mobileBox) return;

            if (campaignLeads.length === 0) {
                if (tbody) {
                    tbody.innerHTML = `
                        <tr>
                            <td colspan="6" class="p-12 text-center text-slate-400">
                                <i class="fas fa-file-csv text-3xl mb-2 opacity-50 block"></i>
                                <p class="font-bold text-xs">No businesses loaded yet.</p>
                                <p class="text-[11px] text-slate-400 mt-1">Upload a CSV or click <button type="button" onclick="loadSampleBetulLeads()" class="text-indigo-600 font-bold hover:underline">"Load Sample Betul Directory"</button> above to start.</p>
                            </td>
                        </tr>
                    `;
                }
                if (mobileBox) {
                    mobileBox.innerHTML = `
                        <div class="p-8 text-center text-slate-400 bg-white rounded-xl border border-slate-200">
                            <i class="fas fa-file-csv text-3xl mb-2 opacity-50 block"></i>
                            <p class="font-bold text-xs">No businesses loaded yet.</p>
                            <p class="text-[11px] text-slate-400 mt-1">Upload a CSV or click <button type="button" onclick="loadSampleBetulLeads()" class="text-indigo-600 font-bold hover:underline">"Load Sample Betul Directory"</button> above to start.</p>
                        </div>
                    `;
                }
                return;
            }

            const filtered = campaignLeads.filter(l => {
                if (!search) return true;
                return (l.business_name || '').toLowerCase().includes(search) ||
                       (l.category || '').toLowerCase().includes(search) ||
                       (l.area || '').toLowerCase().includes(search) ||
                       (l.phone || '').includes(search);
            });

            if (filtered.length === 0) {
                if (tbody) tbody.innerHTML = `<tr><td colspan="6" class="p-8 text-center text-slate-400 text-xs">No businesses match "${escapeHtml(search)}".</td></tr>`;
                if (mobileBox) mobileBox.innerHTML = `<div class="p-6 text-center text-slate-400 text-xs bg-white rounded-xl border border-slate-200">No businesses match "${escapeHtml(search)}".</div>`;
                return;
            }

            const statusBadges = {
                ready: '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200 whitespace-nowrap">Ready</span>',
                generating: '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-700 animate-pulse whitespace-nowrap">Writing...</span>',
                sent: '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 whitespace-nowrap">✅ Sent</span>',
                failed: '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300 whitespace-nowrap">❌ Failed</span>'
            };

            if (tbody) {
                tbody.innerHTML = filtered.map(lead => {
                    const isValidPhone = lead.phone && lead.phone.length >= 10;
                    const statusBadge = statusBadges[lead.status] || statusBadges.ready;

                    return `
                        <tr class="hover:bg-slate-50/70 transition border-b border-slate-100 ${lead.selected ? '' : 'opacity-60 bg-slate-50/40'}">
                            <td class="p-3 text-center">
                                <input type="checkbox" ${lead.selected ? 'checked' : ''} onchange="toggleCampaignLeadSelect(${lead.id}, this.checked)" class="rounded text-emerald-600 cursor-pointer">
                            </td>
                            <td class="p-3">
                                ${lead.business_name
                                    ? `<span class="font-extrabold text-slate-900 block leading-tight text-xs">${escapeHtml(lead.business_name)}</span>`
                                    : `<span class="font-bold text-slate-400 italic block leading-tight text-xs">Unnamed Lead #${lead.id}</span>`}
                                <span class="inline-block mt-0.5 px-2 py-0.2 rounded-full text-[9px] font-bold bg-blue-50 text-blue-700 border border-blue-200">${escapeHtml(lead.category || 'Business')}</span>
                            </td>
                            <td class="p-3 text-slate-600 text-xs font-medium">
                                ${lead.area
                                    ? `<i class="fas fa-location-dot text-slate-400 mr-1 text-[10px]"></i>${escapeHtml(lead.area)}`
                                    : `<span class="text-slate-400 italic text-[11px]">Not specified</span>`}
                            </td>
                            <td class="p-3">
                                <div class="relative">
                                    <input type="text"
                                           value="${escapeHtml(lead.phone || '')}"
                                           placeholder="Enter 10-digit phone"
                                           onchange="updateCampaignLeadPhone(${lead.id}, this.value)"
                                           class="w-full font-mono text-[11px] px-2.5 py-1 rounded-lg border ${isValidPhone ? 'border-emerald-300 bg-emerald-50/40 text-emerald-900' : 'border-amber-300 bg-amber-50/40 text-amber-900'} focus:outline-none focus:ring-1 focus:ring-indigo-500">
                                    ${!isValidPhone ? '<span class="text-[9px] text-amber-700 font-semibold block mt-0.5">⚠️ Missing phone</span>' : ''}
                                </div>
                            </td>
                            <td class="p-3">
                                <div class="space-y-1">
                                    <textarea rows="2"
                                              placeholder="Click 'Generate AI Messages' or type custom message..."
                                              onchange="updateCampaignLeadMessage(${lead.id}, this.value)"
                                              class="w-full text-xs p-2 rounded-lg border border-slate-200 focus:outline-none focus:ring-1 focus:ring-indigo-500 bg-white font-sans resize-y leading-relaxed">${escapeHtml(lead.personalized_message || '')}</textarea>
                                    <div class="flex items-center justify-between text-[10px] text-slate-400">
                                        <span>${(lead.personalized_message || '').length} chars</span>
                                        <button type="button" onclick="regenerateSingleLeadMessage(${lead.id})" title="Regenerate this specific message with AI" class="text-indigo-600 hover:text-indigo-800 font-bold flex items-center space-x-1">
                                            <i class="fas fa-rotate"></i><span>AI Rewrite</span>
                                        </button>
                                    </div>
                                </div>
                            </td>
                            <td class="p-3 text-right">
                                ${statusBadge}
                            </td>
                        </tr>
                    `;
                }).join('');
            }

            if (mobileBox) {
                mobileBox.innerHTML = filtered.map(lead => {
                    const isValidPhone = lead.phone && lead.phone.length >= 10;
                    const statusBadge = statusBadges[lead.status] || statusBadges.ready;

                    return `
                        <div class="bg-white rounded-xl border border-slate-200 p-3 space-y-2.5 shadow-xs ${lead.selected ? '' : 'opacity-65 bg-slate-50/70'}">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex items-start space-x-2.5 min-w-0">
                                    <input type="checkbox" ${lead.selected ? 'checked' : ''} onchange="toggleCampaignLeadSelect(${lead.id}, this.checked)" class="mt-0.5 rounded text-emerald-600 cursor-pointer w-4 h-4 flex-shrink-0">
                                    <div class="min-w-0">
                                        ${lead.business_name
                                            ? `<span class="font-extrabold text-slate-900 block leading-tight text-xs break-words">${escapeHtml(lead.business_name)}</span>`
                                            : `<span class="font-bold text-slate-400 italic block leading-tight text-xs">Unnamed Lead #${lead.id}</span>`}
                                        <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                            <span class="inline-block px-2 py-0.5 rounded-full text-[9px] font-bold bg-blue-50 text-blue-700 border border-blue-200">${escapeHtml(lead.category || 'Business')}</span>
                                            ${lead.area
                                                ? `<span class="text-[11px] text-slate-500 font-medium truncate max-w-full"><i class="fas fa-location-dot text-slate-400 mr-1 text-[10px]"></i>${escapeHtml(lead.area)}</span>`
                                                : `<span class="text-[11px] text-slate-400 italic">No locality</span>`}
                                        </div>
                                    </div>
                                </div>
                                <div class="flex-shrink-0">${statusBadge}</div>
                            </div>

                            <div>
                                <input type="text"
                                       value="${escapeHtml(lead.phone || '')}"
                                       placeholder="Enter 10-digit WhatsApp phone"
                                       onchange="updateCampaignLeadPhone(${lead.id}, this.value)"
                                       class="w-full font-mono text-xs px-3 py-2 rounded-lg border ${isValidPhone ? 'border-emerald-300 bg-emerald-50/40 text-emerald-900' : 'border-amber-300 bg-amber-50/40 text-amber-900'} focus:outline-none focus:ring-1 focus:ring-indigo-500">
                                ${!isValidPhone ? '<span class="text-[10px] text-amber-700 font-semibold block mt-1">⚠️ Missing valid 10+ digit phone</span>' : ''}
                            </div>

                            <div class="space-y-1.5">
                                <textarea rows="3"
                                          placeholder="Tap 'Generate AI Messages' or type custom message..."
                                          onchange="updateCampaignLeadMessage(${lead.id}, this.value)"
                                          class="w-full text-xs p-2.5 rounded-lg border border-slate-200 focus:outline-none focus:ring-1 focus:ring-indigo-500 bg-slate-50/60 font-sans resize-y leading-relaxed">${escapeHtml(lead.personalized_message || '')}</textarea>
                                <div class="flex items-center justify-between text-[11px] text-slate-500">
                                    <span>${(lead.personalized_message || '').length} chars</span>
                                    <button type="button" onclick="regenerateSingleLeadMessage(${lead.id})" class="px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold flex items-center space-x-1 transition">
                                        <i class="fas fa-rotate"></i><span>AI Rewrite</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        function toggleCampaignLeadSelect(id, checked) {
            const lead = campaignLeads.find(l => l.id === id);
            if (lead) lead.selected = checked;
            updateCampaignSelectionStats();
        }

        function campaignSelectAll(state) {
            campaignLeads.forEach(l => l.selected = state);
            const headerCheck = document.getElementById('campaign-header-check');
            if (headerCheck) headerCheck.checked = state;
            renderCampaignLeadsTable();
        }

        function campaignSelectWithPhoneOnly() {
            let count = 0;
            campaignLeads.forEach(l => {
                const ok = Boolean(l.phone && l.phone.length >= 10);
                l.selected = ok;
                if (ok) count++;
            });
            const headerCheck = document.getElementById('campaign-header-check');
            if (headerCheck) headerCheck.checked = count > 0 && count === campaignLeads.length;
            renderCampaignLeadsTable();
            if (count === 0) {
                alert('No leads currently have valid 10+ digit phone numbers.');
            }
        }

        function toggleCampaignHeaderCheck(checked) {
            campaignSelectAll(checked);
        }

        function updateCampaignLeadPhone(id, val) {
            const lead = campaignLeads.find(l => l.id === id);
            if (lead) {
                const extracted = extractPhoneNumber(val, { strict: false });
                if (extracted) {
                    lead.phone = extracted;
                } else {
                    let digits = String(val || '').replace(/[^0-9]/g, '');
                    if (digits.length === 10) digits = '91' + digits;
                    lead.phone = digits;
                }
            }
            renderCampaignCsvMapper();
            renderCampaignLeadsTable();
        }

        function updateCampaignLeadMessage(id, val) {
            const lead = campaignLeads.find(l => l.id === id);
            if (lead) lead.personalized_message = val.trim();
        }

        function filterCampaignTable() {
            renderCampaignLeadsTable();
        }

        function clearCampaignLeads() {
            if (campaignLeads.length === 0) return;
            if (!confirm('Clear all loaded campaign leads?')) return;
            campaignLeads = [];
            campaignRawTable = null;
            renderCampaignCsvMapper();
            renderCampaignLeadsTable();
        }

        function updateCampaignSelectionStats() {
            const selected = campaignLeads.filter(l => l.selected);
            const valid = selected.filter(l => l.phone && l.phone.length >= 10);
            const genTargetCount = selected.length > 0 ? selected.length : campaignLeads.length;
            const badge = document.getElementById('campaign-selected-count-badge');
            const validBadge = document.getElementById('campaign-valid-phone-count');
            const sendLabel = document.getElementById('campaign-send-label');
            const sendBtn = document.getElementById('campaign-send-btn');
            const genBtn = document.getElementById('campaign-generate-btn');
            const genLabel = document.getElementById('campaign-generate-label');

            if (badge) badge.innerText = `${selected.length} of ${campaignLeads.length} selected`;
            if (validBadge) validBadge.innerText = valid.length;
            if (sendLabel) sendLabel.innerText = `Send Personalized Messages (${valid.length} Businesses)`;
            if (sendBtn) sendBtn.disabled = valid.length === 0;
            if (genLabel) {
                genLabel.innerText = selected.length > 0 && selected.length < campaignLeads.length
                    ? `Generate AI Personalized Messages (${selected.length} Selected)`
                    : `Generate AI Personalized Messages for All (${genTargetCount} Businesses)`;
            }
            if (genBtn) genBtn.disabled = campaignLeads.length === 0;
        }

        function quickFillTestPhone() {
            const selected = campaignLeads.filter(l => l.selected);
            if (selected.length === 0) {
                alert('Please select at least one business in the table first.');
                return;
            }

            const defaultNum = '918815081605';
            const input = prompt(`Enter WhatsApp Phone Number to assign to ${selected.length} selected businesses:\n(e.g., 918815081605 or 10-digit number)`, defaultNum);
            if (!input) return;

            let digits = input.replace(/[^0-9]/g, '');
            if (digits.length === 10) digits = '91' + digits;
            if (digits.length < 10) {
                alert('Invalid phone number. Please enter at least 10 digits.');
                return;
            }

            selected.forEach(lead => {
                lead.phone = digits;
            });

            renderCampaignCsvMapper();
            renderCampaignLeadsTable();
            alert(`✅ Filled phone ${digits} across ${selected.length} selected businesses!`);
        }

        async function generateAllPersonalizedMessages(customTargetLeads = null) {
            if (campaignLeads.length === 0) {
                alert('Please upload or load businesses first.');
                return;
            }

            const isAutoTriggered = Array.isArray(customTargetLeads);
            const targetLeads = isAutoTriggered
                ? customTargetLeads
                : (campaignLeads.filter(l => l.selected).length > 0 ? campaignLeads.filter(l => l.selected) : campaignLeads);

            if (targetLeads.length === 0) {
                if (!isAutoTriggered) alert('Please select at least one business first.');
                return;
            }

            const goal = (document.getElementById('campaign-goal-input')?.value || '').trim();
            const tone = document.getElementById('campaign-tone-select')?.value || 'friendly_warm';
            const genBtn = document.getElementById('campaign-generate-btn');
            const genLabel = document.getElementById('campaign-generate-label');

            if (genBtn) genBtn.disabled = true;

            const CHUNK_SIZE = 5;
            let totalUpdated = 0;
            let failedChunks = 0;
            let lastEngine = 'printingtask AI Engine';

            try {
                for (let i = 0; i < targetLeads.length; i += CHUNK_SIZE) {
                    const chunk = targetLeads.slice(i, i + CHUNK_SIZE);
                    chunk.forEach(l => { l.status = 'generating'; });
                    renderCampaignLeadsTable();

                    const processed = Math.min(i + CHUNK_SIZE, targetLeads.length);
                    if (genLabel) {
                        genLabel.innerHTML = `<i class="fas fa-spinner fa-spin mr-1"></i> Generating All Pitches (${processed}/${targetLeads.length})...`;
                    }

                    try {
                        const res = await fetch('/api/dashboard/ai-personalize-campaign', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({
                                leads: chunk,
                                campaign_goal: goal,
                                tone: tone
                            })
                        });

                        const data = await res.json();
                        if (res.ok && data.leads) {
                            if (data.engine_used) lastEngine = data.engine_used;
                            data.leads.forEach(item => {
                                const found = campaignLeads.find(l => l.id === item.id);
                                if (found) {
                                    found.personalized_message = item.personalized_message;
                                    found.status = 'ready';
                                    totalUpdated++;
                                }
                            });
                        } else {
                            failedChunks++;
                            chunk.forEach(l => { l.status = 'ready'; });
                        }
                    } catch (chunkErr) {
                        failedChunks++;
                        chunk.forEach(l => { l.status = 'ready'; });
                        console.warn("Chunk AI generation warning:", chunkErr);
                    }

                    renderCampaignLeadsTable();
                }

                if (!isAutoTriggered) {
                    const warn = failedChunks > 0 ? ` (${failedChunks} batch error(s) occurred)` : '';
                    alert(`✨ 1-Click Generation Complete: customized messages written for ${totalUpdated} businesses using ${lastEngine}${warn}! Review or click Send whenever ready.`);
                }
            } catch (err) {
                console.error("AI campaign generation error:", err);
                targetLeads.forEach(l => { if (l.status === 'generating') l.status = 'ready'; });
                if (!isAutoTriggered) alert("AI generation encountered an issue: " + err.message);
            } finally {
                if (genBtn) genBtn.disabled = false;
                updateCampaignSelectionStats();
                renderCampaignLeadsTable();
            }
        }

        async function regenerateSingleLeadMessage(leadId) {
            const lead = campaignLeads.find(l => l.id === leadId);
            if (!lead) return;

            const goal = (document.getElementById('campaign-goal-input')?.value || '').trim();
            const tone = document.getElementById('campaign-tone-select')?.value || 'friendly_warm';
            lead.status = 'generating';
            renderCampaignLeadsTable();

            try {
                const res = await fetch('/api/dashboard/ai-personalize-campaign', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        leads: [lead],
                        campaign_goal: goal,
                        tone: tone
                    })
                });
                const data = await res.json();
                if (res.ok && data.leads && data.leads.length > 0) {
                    lead.personalized_message = data.leads[0].personalized_message;
                }
            } catch (err) {
                console.error("Single lead rewrite error:", err);
            } finally {
                lead.status = 'ready';
                renderCampaignLeadsTable();
            }
        }

        async function executeCampaignSend() {
            const selected = campaignLeads.filter(l => l.selected);
            const withValidPhone = selected.filter(l => l.phone && l.phone.length >= 10);

            if (withValidPhone.length === 0) {
                alert('No valid leads ready to send. Ensure leads are selected and have valid 10+ digit phone numbers.');
                return;
            }

            const missingMsgLeads = withValidPhone.filter(l => !(l.personalized_message || '').trim());
            if (missingMsgLeads.length > 0) {
                if (!confirm(`${missingMsgLeads.length} selected business(es) don't have customized messages yet. Generate personalized AI messages in 1 click now and proceed to send?`)) {
                    return;
                }
                await generateAllPersonalizedMessages(missingMsgLeads);
            }

            const valid = selected.filter(l => l.phone && l.phone.length >= 10 && (l.personalized_message || '').trim());
            if (valid.length === 0) {
                alert('Unable to generate messages for selected leads. Please verify lead details and try again.');
                return;
            }

            const sendMeta = document.getElementById('campaign-send-meta')?.checked ?? true;
            const saveLeads = document.getElementById('campaign-save-leads')?.checked ?? true;
            const presetSelect = document.getElementById('campaign-preset-select');
            const campaignTitle = presetSelect ? presetSelect.options[presetSelect.selectedIndex].text : 'AI Campaign';

            const confirmMsg = `Send tailored WhatsApp messages to ${valid.length} businesses via ${sendMeta ? 'official Meta WhatsApp Cloud API' : 'simulated WhatsApp'} in safe batches?`;
            const okToProceed = await confirmWithBillingEstimate(valid.map(v => v.phone), confirmMsg);
            if (!okToProceed) return;

            const sendBtn = document.getElementById('campaign-send-btn');
            const progBox = document.getElementById('campaign-progress-box');
            const progText = document.getElementById('campaign-progress-text');
            const progPct = document.getElementById('campaign-progress-pct');
            const progBar = document.getElementById('campaign-progress-bar');
            const logBox = document.getElementById('campaign-log-box');

            if (sendBtn) sendBtn.disabled = true;
            if (progBox) progBox.classList.remove('hidden');
            if (progText) progText.innerHTML = `<i class="fas fa-spinner fa-spin mr-1"></i> Initializing campaign for ${valid.length} businesses...`;
            if (progBar) progBar.style.width = '5%';
            if (progPct) progPct.innerText = '5%';
            if (logBox) logBox.innerHTML = `<div>🚀 Starting AI Personalized WhatsApp Campaign (${valid.length} recipients, batch size: 5)...</div>`;

            let totalSent = 0;
            let totalFailed = 0;
            const SEND_CHUNK_SIZE = 5;
            const totalValid = valid.length;

            try {
                for (let i = 0; i < totalValid; i += SEND_CHUNK_SIZE) {
                    const chunk = valid.slice(i, i + SEND_CHUNK_SIZE);
                    const batchNum = Math.floor(i / SEND_CHUNK_SIZE) + 1;
                    const totalBatches = Math.ceil(totalValid / SEND_CHUNK_SIZE);

                    const pct = Math.round((i / totalValid) * 100);
                    if (progBar) progBar.style.width = `${pct}%`;
                    if (progPct) progPct.innerText = `${pct}%`;
                    if (progText) progText.innerHTML = `<i class="fas fa-spinner fa-spin mr-1"></i> Sending batch ${batchNum}/${totalBatches} (${i}/${totalValid} dispatched)...`;

                    try {
                        const payload = {
                            personalized_messages: chunk.map(l => ({
                                phone: l.phone,
                                name: l.business_name,
                                message: l.personalized_message,
                                category: l.category,
                                area: l.area,
                                website: l.website || ''
                            })),
                            send_via_meta: sendMeta,
                            add_as_leads: saveLeads,
                            lead_source: `Campaign: ${campaignTitle}`
                        };

                        const res = await fetch('/api/dashboard/broadcast', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload)
                        });

                        const data = await res.json();
                        if (!res.ok || data.error) {
                            throw new Error(data.error || `HTTP ${res.status} on batch ${batchNum}`);
                        }

                        totalSent += (data.sent || 0);
                        totalFailed += (data.failed || 0);

                        if (data.results && Array.isArray(data.results)) {
                            data.results.forEach(r => {
                                const lead = campaignLeads.find(l => l.phone === r.phone || (l.business_name && l.business_name === r.name));
                                if (lead) {
                                    lead.status = (r.status === 'sent' || r.status === 'simulated') ? 'sent' : 'failed';
                                }
                                if (logBox) {
                                    const isSuccess = (r.status === 'sent' || r.status === 'simulated');
                                    const icon = isSuccess ? '✅' : '❌';
                                    const color = isSuccess ? 'text-emerald-700' : 'text-rose-600';
                                    logBox.innerHTML += `<div class="${color}">${icon} [${r.status.toUpperCase()}] ${escapeHtml(r.name || r.phone)}: ${escapeHtml(r.status)} ${r.error ? `(${escapeHtml(r.error)})` : ''}</div>`;
                                }
                            });
                        }
                    } catch (batchErr) {
                        console.error(`Batch ${batchNum} error:`, batchErr);
                        chunk.forEach(l => {
                            l.status = 'failed';
                            if (logBox) {
                                logBox.innerHTML += `<div class="text-rose-600 font-bold">❌ [FAILED] ${escapeHtml(l.business_name || l.phone)}: ${escapeHtml(batchErr.message)}</div>`;
                            }
                        });
                        totalFailed += chunk.length;
                    }

                    if (logBox) logBox.scrollTop = logBox.scrollHeight;
                    renderCampaignLeadsTable();
                    // Short pause between batches for smooth network and browser performance
                    await new Promise(r => setTimeout(r, 250));
                }

                if (progBar) progBar.style.width = '100%';
                if (progPct) progPct.innerText = '100%';
                if (progText) progText.innerHTML = `<i class="fas fa-check-circle text-emerald-600 mr-1"></i> Campaign Finished!`;
                if (logBox) {
                    logBox.innerHTML += `<div class="text-emerald-700 font-bold border-t border-slate-200 pt-1 mt-1">🏁 Campaign Complete: ${totalSent} delivered, ${totalFailed} failed.</div>`;
                    logBox.scrollTop = logBox.scrollHeight;
                }

                renderCampaignLeadsTable();
                if (typeof fetchData === 'function') fetchData();
                if (typeof loadLeadsTable === 'function') loadLeadsTable();

                alert(`🎉 Campaign completed! ${totalSent} messages dispatched successfully, ${totalFailed} failed. All conversations and leads have been updated in your CRM.`);
            } catch (err) {
                console.error("Campaign send fatal error:", err);
                if (progText) progText.innerHTML = `<i class="fas fa-circle-exclamation text-rose-600 mr-1"></i> Dispatch encountered an issue`;
                if (logBox) logBox.innerHTML += `<div class="text-rose-600 font-bold">❌ Error: ${escapeHtml(err.message)}</div>`;
                alert("Campaign send encountered an issue: " + err.message);
            } finally {
                if (sendBtn) sendBtn.disabled = false;
            }
        }

        // ==================== BULK BROADCAST & LEADS CRM ====================

        function parseBroadcastNumbers(rawText) {
            if (!rawText) return [];
            const tokens = rawText.split(/[\n,;]+/);
            const valid = [];
            const seen = new Set();
            for (let t of tokens) {
                let digits = t.replace(/[^0-9]/g, '');
                if (digits.length === 10) {
                    digits = '91' + digits;
                }
                if (digits.length >= 10 && !seen.has(digits)) {
                    seen.add(digits);
                    valid.push(digits);
                }
            }
            return valid;
        }

        function handleBroadcastNumbersInput() {
            const input = document.getElementById('broadcast-numbers-input');
            const badge = document.getElementById('broadcast-number-badge');
            const freeBadge = document.getElementById('broadcast-free-eligible-badge');
            if (!input || !badge) return;
            const valid = parseBroadcastNumbers(input.value);
            badge.innerText = `${valid.length} valid number${valid.length === 1 ? '' : 's'}`;
            if (valid.length > 0) {
                badge.className = 'px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800';
            } else {
                badge.className = 'px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-200 text-slate-700';
            }
            if (freeBadge) {
                const freeSet = new Set(
                    (allConversations || [])
                        .filter(c => c.free_window_active && c.phone_number)
                        .map(c => String(c.phone_number).replace(/[^0-9]/g, ''))
                );
                const freeMatched = valid.filter(v => freeSet.has(v)).length;
                if (valid.length > 0 && freeMatched > 0) {
                    freeBadge.innerText = `🟢 ${freeMatched} Free 24h Window (₹0)`;
                    freeBadge.classList.remove('hidden');
                } else {
                    freeBadge.classList.add('hidden');
                }
            }
        }

        function clearBroadcastNumbers() {
            const input = document.getElementById('broadcast-numbers-input');
            if (input) input.value = '';
            handleBroadcastNumbersInput();
        }

        function handleBroadcastFileUpload(event) {
            const file = event.target.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function(e) {
                const content = e.target.result;
                const input = document.getElementById('broadcast-numbers-input');
                if (input) {
                    input.value = (input.value ? input.value + '\n' : '') + content;
                    handleBroadcastNumbersInput();
                }
            };
            reader.readAsText(file);
        }

        function updateBroadcastContactsCount() {
            const el = document.getElementById('broadcast-contacts-count');
            if (el && allConversations) {
                el.innerText = allConversations.length;
            }
            const freeEl = document.getElementById('broadcast-free-window-count');
            if (freeEl && allConversations) {
                freeEl.innerText = allConversations.filter(c => c.free_window_active).length;
            }
        }

        function loadExistingContactsToBroadcast() {
            if (!allConversations || allConversations.length === 0) {
                alert('No existing conversations found to import.');
                return;
            }
            if (typeof switchCampaignMode === 'function') switchCampaignMode('static');
            const existingNumbers = allConversations.map(c => c.phone_number).filter(Boolean);
            const input = document.getElementById('broadcast-numbers-input');
            if (input) {
                const existingSet = new Set(parseBroadcastNumbers(input.value));
                existingNumbers.forEach(p => existingSet.add(String(p).replace(/[^0-9]/g, '')));
                input.value = Array.from(existingSet).join('\n');
                handleBroadcastNumbersInput();
            }
        }

        function loadFreeWindowContactsToBroadcast() {
            const activeEligible = (allConversations || []).filter(c => c.free_window_active && c.phone_number);
            if (activeEligible.length === 0) {
                alert('No customers currently have an active 🟢 24-hour free window.');
                return;
            }
            if (typeof switchCampaignMode === 'function') switchCampaignMode('static');
            const metaSel = document.getElementById('broadcast-meta-template-select');
            if (metaSel) metaSel.value = '';
            const input = document.getElementById('broadcast-numbers-input');
            if (input) {
                input.value = activeEligible.map(c => c.phone_number).join('\n');
                handleBroadcastNumbersInput();
            }
        }

        function populateBroadcastTemplateDropdown() {
            const select = document.getElementById('broadcast-template-select');
            if (!select) return;
            select.innerHTML = '<option value="">-- Choose Template --</option>' +
                allTemplates.map(t => `<option value="${escapeHtml(t.content)}">${escapeHtml(t.title)}</option>`).join('');
        }

        function insertBroadcastTemplate() {
            const select = document.getElementById('broadcast-template-select');
            const input = document.getElementById('broadcast-message-input');
            if (select && input && select.value) {
                input.value = select.value;
            }
        }

        async function startBulkBroadcast() {
            const numInput = document.getElementById('broadcast-numbers-input');
            const msgInput = document.getElementById('broadcast-message-input');
            const sendMeta = document.getElementById('broadcast-send-meta').checked;
            const saveLeads = document.getElementById('broadcast-save-leads').checked;
            const btn = document.getElementById('broadcast-send-btn');
            const statusBadge = document.getElementById('broadcast-status-badge');
            const progressBar = document.getElementById('broadcast-progress-bar');
            const statTotal = document.getElementById('broadcast-stat-total');
            const statSent = document.getElementById('broadcast-stat-sent');
            const statFailed = document.getElementById('broadcast-stat-failed');
            const logBox = document.getElementById('broadcast-log-box');

            const validNumbers = parseBroadcastNumbers(numInput.value);
            const message = (msgInput.value || '').trim();
            const metaTplVal = (document.getElementById('broadcast-meta-template-select')?.value || '').trim();
            const [tplName, tplLang, tplHasVar] = metaTplVal ? metaTplVal.split('|') : ['', 'en_US', '0'];

            if (validNumbers.length === 0) {
                alert('Please enter at least one valid 10+ digit phone number.');
                return;
            }
            if (!message && !tplName) {
                alert('Please select an Official Meta Approved Template OR write a message before broadcasting.');
                return;
            }

            const confirmMsg = `Are you sure you want to send this message to ${validNumbers.length} recipients${sendMeta ? ' via official Meta WhatsApp' : ' (simulated)'}?`;
            const okToProceed = await confirmWithBillingEstimate(validNumbers, confirmMsg);
            if (!okToProceed) return;

            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Sending Broadcast...';
            statusBadge.className = 'px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800';
            statusBadge.innerText = 'Broadcasting...';
            progressBar.style.width = '20%';
            logBox.innerHTML = `<div class="text-indigo-600 font-bold">🚀 Starting broadcast to ${validNumbers.length} recipients...</div>`;

            try {
                const directoryNames = {};
                getMergedTemplateBulkDirectory().forEach(d => {
                    if (d.phone && d.name) directoryNames[d.phone] = d.name;
                });

                const res = await fetch('/api/dashboard/broadcast', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        numbers: validNumbers,
                        phone_numbers: validNumbers,
                        recipient_names: directoryNames,
                        message: message,
                        template_name: tplName || '',
                        template_language: tplLang || 'en_US',
                        template_has_var: tplHasVar === '1',
                        send_via_meta: sendMeta,
                        add_as_leads: saveLeads,
                        lead_source: 'Bulk Broadcast'
                    })
                });

                const data = await res.json();
                if (!res.ok || data.error) {
                    throw new Error(data.error || 'Failed to complete broadcast');
                }

                statTotal.innerText = data.total;
                statSent.innerText = data.sent;
                statFailed.innerText = data.failed;
                progressBar.style.width = '100%';

                if (data.failed > 0) {
                    statusBadge.className = 'px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800';
                    statusBadge.innerText = `Completed with ${data.failed} fails`;
                } else {
                    statusBadge.className = 'px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800';
                    statusBadge.innerText = 'All Sent Successfully!';
                }

                let logsHtml = `<div class="text-emerald-600 font-bold">✅ Completed: ${data.sent} sent, ${data.failed} failed.</div>`;
                (data.results || []).forEach(r => {
                    const ok = r.status === 'sent' || r.status === 'simulated';
                    const icon = ok ? '✅' : '❌';
                    const color = ok ? 'text-slate-700' : 'text-rose-600 font-bold';
                    const modeTag = r.delivery_mode === 'free_window_text'
                        ? '🟢 Free 24h (₹0)'
                        : (r.delivery_mode === 'meta_template' ? '📋 Meta Template' : (r.delivery_mode === 'simulated' ? '🧪 Simulated' : '📝 Free-Text'));
                    const errTxt = r.error ? ` — ${escapeHtml(r.error)}` : '';
                    logsHtml += `<div class="${color}">${icon} +${escapeHtml(r.phone)}: ${escapeHtml(r.status)} [${modeTag}]${errTxt}</div>`;
                });
                logBox.innerHTML = logsHtml;

                // Refresh Leads and Conversations
                loadLeadsTable();
                fetchData(true);

            } catch (err) {
                statusBadge.className = 'px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800';
                statusBadge.innerText = 'Error';
                logBox.innerHTML += `<div class="text-rose-600 font-bold">❌ Error: ${err.message}</div>`;
                alert('Broadcast failed: ' + err.message);
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-paper-plane mr-2"></i> Send Bulk Broadcast';
            }
        }

        async function loadLeadsTable() {
            const tbody = document.getElementById('leads-table-body');
            const badge = document.getElementById('leads-count-badge');

            try {
                const res = await fetch('/api/dashboard/leads');
                const data = await res.json();
                const leads = data.leads || [];
                allLeads = leads;

                if (badge) badge.innerText = `${leads.length} Lead${leads.length === 1 ? '' : 's'}`;
                if (!tbody) return;

                if (leads.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="3" class="p-4 text-center text-slate-400 italic">No leads recorded yet.</td></tr>';
                    return;
                }

                tbody.innerHTML = leads.map(l => `
                    <tr class="hover:bg-slate-50 transition">
                        <td class="p-2 font-mono font-bold text-slate-800">+${escapeHtml(l.phone_number)}</td>
                        <td class="p-2">
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold ${l.status === 'Contacted' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-700'}">${escapeHtml(l.status || 'New')}</span>
                        </td>
                        <td class="p-2 text-right space-x-1">
                            <button onclick="selectChat('${l.phone_number}', '${escapeHtml(l.name || 'Lead')}'); switchTab('chats');" class="px-2 py-1 rounded bg-emerald-50 text-emerald-700 font-bold hover:bg-emerald-600 hover:text-white transition text-[10px]" title="Open Chat">
                                <i class="fas fa-comment"></i>
                            </button>
                            <button onclick="deleteLeadItem(${l.id})" class="text-slate-300 hover:text-rose-500 p-1 transition text-[10px]" title="Delete Lead">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                `).join('');
            } catch (err) {
                console.error('Error loading leads:', err);
            }
        }

        async function deleteLeadItem(id) {
            if (!confirm('Delete this lead?')) return;
            try {
                const res = await fetch(`/api/dashboard/leads/${id}`, { method: 'DELETE' });
                if (res.ok) loadLeadsTable();
            } catch (e) {
                console.error(e);
            }
        }

        // ==================== ONE-CLICK PROMOTIONAL SENDER ====================

        const promoPresets = {
            security: "Namaste! 🙏 Special offer from printingtask: Get HD Flex Banners, Star Flex & Shop Glow Sign Boards printed at best local rates with fast delivery. Reply with your size (in feet) to get an instant quote! 🪧",
            appify: "Namaste! 💳 Need Visiting Cards? Get 1000 premium 350 GSM Matte or Glossy Visiting Cards from printingtask at special rates. Reply here to see design samples! 🖨️",
            webdev: "Namaste! 💌 Planning a wedding or event? Explore printingtask's latest Designer Wedding / Shadi Cards and invitation collection. Reply here to book a sample viewing or get rates!",
            blockchain: "Namaste! 📄 Need Pamphlets, Flyers, Bill Books or Rubber Stamps for your business? printingtask offers bulk wholesale printing with fast turnaround. Reply with your quantity for a quote!"
        };

        function openPromoModalForCurrent() {
            if (!currentPhone) {
                alert('Please select a customer chat first.');
                return;
            }
            const modal = document.getElementById('promo-modal');
            const recipientLabel = document.getElementById('promo-modal-recipient');
            const timerBadge = document.getElementById('promo-modal-timer-badge');
            const msgArea = document.getElementById('promo-modal-message');

            const conv = (allConversations || []).find(c => c.phone_number === currentPhone);
            const name = currentContactName || currentPhone;

            if (recipientLabel) recipientLabel.innerText = `${name} (+${currentPhone})`;
            if (timerBadge && conv && conv.free_window_active) {
                timerBadge.innerText = `${formatFreeWindowCountdown(conv.free_window_remaining_seconds)}`;
                timerBadge.className = 'px-2.5 py-1 rounded-full text-xs font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-300';
            } else if (timerBadge) {
                timerBadge.innerText = 'Window Expired';
                timerBadge.className = 'px-2.5 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-500 border border-slate-200';
            }

            if (msgArea && !msgArea.value.trim()) {
                applyPromoPreset('security');
            }

            modal?.classList.remove('hidden');
        }

        function closePromoModal() {
            document.getElementById('promo-modal')?.classList.add('hidden');
        }

        function applyPromoPreset(presetKey) {
            const msgArea = document.getElementById('promo-modal-message');
            if (msgArea && promoPresets[presetKey]) {
                msgArea.value = promoPresets[presetKey];
            }
        }

        async function sendPromoModalMessage() {
            const msgArea = document.getElementById('promo-modal-message');
            const btn = document.getElementById('promo-send-btn');
            const message = (msgArea?.value || '').trim();

            if (!currentPhone) {
                alert('No active recipient selected.');
                return;
            }
            if (!message) {
                alert('Please enter a promotional message to send.');
                return;
            }

            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Sending Promo...';

            try {
                const res = await fetch('/api/dashboard/send', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        phone: currentPhone,
                        message: message,
                        role: 'agent',
                        send_via_meta: true
                    })
                });

                const data = await res.json();
                if (res.ok) {
                    closePromoModal();
                    await loadMessages(true);
                    fetchData(true);
                } else {
                    alert('Error sending promo: ' + (data.error || 'Failed to send message'));
                }
            } catch (err) {
                alert('Failed to send promo: ' + err.message);
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-paper-plane mr-1"></i> Send Free Promo Now (₹0)';
            }
        }

        // Live 1-second countdown ticker for free window remaining time
        setInterval(() => {
            if (allConversations && allConversations.length > 0) {
                allConversations.forEach(c => {
                    if (c.free_window_remaining_seconds > 0) {
                        c.free_window_remaining_seconds -= 1;
                        if (c.free_window_remaining_seconds <= 0) {
                            c.free_window_active = false;
                        }
                    }
                });
            }
            if (currentPhone && allConversations) {
                const activeConv = allConversations.find(c => c.phone_number === currentPhone);
                if (activeConv) updateActiveFreeWindowUI(activeConv);
            }
        }, 1000);

        // Initialize & Auto Poll every 3 seconds when authenticated
        bootstrapAuthAndDashboard();
        setInterval(() => {
            if (isAuthenticated) {
                fetchData(false);
                pollIncomingWhatsAppCalls();
            }
        }, 3000);

        // ====================================================================
        // WHATSAPP CLOUD CALLING & WEBRTC SOFTPHONE ENGINE
        // ====================================================================
        let waActiveCall = null;
        let waPeerConnection = null;
        let waLocalStream = null;
        let waCallTimerInterval = null;
        let waCallSeconds = 0;

        async function checkCallingApiStatus() {
            const badge = document.getElementById('calling-api-badge');
            if (badge) badge.textContent = 'Checking...';
            try {
                const res = await fetch('/api/dashboard/calling/status');
                const data = await res.json();
                if (!badge) return;
                if (data.success && data.calling_status === 'ENABLED') {
                    badge.className = 'px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-200';
                    badge.textContent = `Calling: ENABLED (${data.phone_number_id || ''})`;
                } else if (data.configured) {
                    badge.className = 'px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-100 text-amber-700 border border-amber-200';
                    badge.textContent = `Calling: ${data.calling_status || 'DISABLED'}`;
                } else {
                    badge.className = 'px-2.5 py-1 rounded-full text-[11px] font-bold bg-red-100 text-red-700 border border-red-200';
                    badge.textContent = 'Not Configured';
                }
            } catch (e) {
                if (badge) badge.textContent = 'Check Failed';
            }
        }

        async function enableCallingApiSetting() {
            try {
                const res = await fetch('/api/dashboard/calling/enable', { method: 'POST' });
                const data = await res.json();
                if (data.success) {
                    alert('WhatsApp Cloud Calling is now ENABLED on this Phone Number ID!');
                    checkCallingApiStatus();
                } else {
                    alert('Could not enable calling via API: ' + (data.error || 'Check Meta token/permissions'));
                }
            } catch (e) {
                alert('Error: ' + e.message);
            }
        }

        async function fetchCallLogs() {
            try {
                const res = await fetch('/api/dashboard/calls');
                const data = await res.json();
                renderCallLogsTable(data.calls || []);
                if (data.active_ringing && (!waActiveCall || waActiveCall.call_id !== data.active_ringing.call_id)) {
                    showIncomingCallPopup(data.active_ringing);
                }
            } catch (e) {
                // Silent poll failure
            }
        }

        async function pollIncomingWhatsAppCalls() {
            try {
                const res = await fetch('/api/dashboard/calls');
                if (!res.ok) return;
                const data = await res.json();
                if (activeTab === 'calls') renderCallLogsTable(data.calls || []);
                if (data.active_ringing) {
                    if (!waActiveCall || waActiveCall.call_id !== data.active_ringing.call_id) {
                        showIncomingCallPopup(data.active_ringing);
                    }
                } else if (waActiveCall && waActiveCall.status === 'ringing' && waActiveCall.direction === 'inbound') {
                    // Remote caller hung up before we answered
                    cleanupWebRtcCall();
                }
            } catch (e) {}
        }

        function renderCallLogsTable(calls) {
            const tbody = document.getElementById('calls-table-body');
            if (!tbody) return;
            if (!calls || calls.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No calls recorded yet.</td></tr>';
                return;
            }
            const statusClasses = {
                ringing: 'bg-amber-100 text-amber-700',
                answered: 'bg-emerald-100 text-emerald-700',
                completed: 'bg-blue-100 text-blue-700',
                missed: 'bg-red-100 text-red-700',
                rejected: 'bg-slate-200 text-slate-700',
                failed: 'bg-red-100 text-red-700'
            };
            tbody.innerHTML = calls.map(c => {
                const badgeCls = statusClasses[c.status] || 'bg-slate-100 text-slate-600';
                const dirIcon = c.direction === 'outbound' ? '<i class="fas fa-arrow-up-right text-indigo-500 mr-1"></i>Outbound' : '<i class="fas fa-arrow-down-left text-emerald-600 mr-1"></i>Inbound';
                return `
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2.5 font-bold text-slate-800">${escapeHtml(c.caller_name || 'Customer')}</td>
                        <td class="px-4 py-2.5 font-mono text-slate-600">+${escapeHtml(c.phone_number)}</td>
                        <td class="px-4 py-2.5 font-semibold text-slate-700">${dirIcon}</td>
                        <td class="px-4 py-2.5"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${badgeCls}">${escapeHtml(c.status)}</span></td>
                        <td class="px-4 py-2.5 text-slate-600">${c.duration_seconds || 0}s</td>
                        <td class="px-4 py-2.5 text-slate-500">${escapeHtml(c.started_at || '')}</td>
                        <td class="px-4 py-2.5 text-right space-x-1">
                            <button type="button" onclick="initiateOutboundWhatsAppCall('${escapeHtml(c.phone_number)}', '${escapeHtml(c.caller_name || 'Customer')}')" class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-bold text-[11px]">Call</button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function showIncomingCallPopup(callObj) {
            waActiveCall = callObj;
            document.getElementById('wa-call-state-label').textContent = 'Incoming WhatsApp Call';
            document.getElementById('wa-call-caller-name').textContent = callObj.caller_name || 'Customer';
            document.getElementById('wa-call-caller-phone').textContent = '+' + (callObj.phone_number || '');
            document.getElementById('wa-call-actions-ringing').classList.remove('hidden');
            document.getElementById('wa-call-actions-active').classList.add('hidden');
            document.getElementById('wa-call-timer').classList.add('hidden');
            document.getElementById('wa-call-popup').classList.remove('hidden');
        }

        async function acceptIncomingWhatsAppCall() {
            if (!waActiveCall) return;
            try {
                waLocalStream = await navigator.mediaDevices.getUserMedia({ audio: true });
                waPeerConnection = new RTCPeerConnection({
                    iceServers: [{ urls: 'stun:stun.l.google.com:19302' }]
                });
                waLocalStream.getTracks().forEach(t => waPeerConnection.addTrack(t, waLocalStream));
                waPeerConnection.ontrack = (ev) => {
                    const audioEl = document.getElementById('wa-remote-audio');
                    if (audioEl && ev.streams[0]) audioEl.srcObject = ev.streams[0];
                };

                if (waActiveCall.sdp_offer) {
                    await waPeerConnection.setRemoteDescription({ type: 'offer', sdp: waActiveCall.sdp_offer });
                    const answer = await waPeerConnection.createAnswer();
                    await waPeerConnection.setLocalDescription(answer);

                    // Wait briefly for ICE candidates to gather
                    await new Promise(resolve => {
                        if (waPeerConnection.iceGatheringState === 'complete') return resolve();
                        const timer = setTimeout(resolve, 1500);
                        waPeerConnection.onicegatheringstatechange = () => {
                            if (waPeerConnection.iceGatheringState === 'complete') {
                                clearTimeout(timer);
                                resolve();
                            }
                        };
                    });

                    const sdpAnswer = waPeerConnection.localDescription.sdp;
                    const res = await fetch('/api/dashboard/calls/action', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ call_id: waActiveCall.call_id, action: 'accept', sdp: sdpAnswer })
                    });
                    const data = await res.json();
                    if (!data.success) {
                        alert('Meta Accept Error: ' + (data.error || 'Failed to accept call'));
                        cleanupWebRtcCall();
                        return;
                    }
                }

                waActiveCall.status = 'answered';
                document.getElementById('wa-call-state-label').textContent = 'Connected (WebRTC Audio)';
                document.getElementById('wa-call-actions-ringing').classList.add('hidden');
                document.getElementById('wa-call-actions-active').classList.remove('hidden');
                startCallTimer();
            } catch (e) {
                alert('Microphone / WebRTC error: ' + e.message);
                cleanupWebRtcCall();
            }
        }

        async function rejectIncomingWhatsAppCall() {
            if (!waActiveCall) return;
            await fetch('/api/dashboard/calls/action', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ call_id: waActiveCall.call_id, action: 'reject' })
            });
            cleanupWebRtcCall();
            fetchCallLogs();
        }

        async function hangupActiveWhatsAppCall() {
            if (waActiveCall && waActiveCall.call_id) {
                await fetch('/api/dashboard/calls/action', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ call_id: waActiveCall.call_id, action: 'terminate' })
                });
            }
            cleanupWebRtcCall();
            fetchCallLogs();
        }

        async function initiateOutboundWhatsAppCall(targetPhone, targetName) {
            const cleanPhone = (targetPhone || '').replace(/[^0-9]/g, '');
            if (!cleanPhone) { alert('Select a valid customer phone number.'); return; }
            try {
                waLocalStream = await navigator.mediaDevices.getUserMedia({ audio: true });
                waPeerConnection = new RTCPeerConnection({
                    iceServers: [{ urls: 'stun:stun.l.google.com:19302' }]
                });
                waLocalStream.getTracks().forEach(t => waPeerConnection.addTrack(t, waLocalStream));
                waPeerConnection.ontrack = (ev) => {
                    const audioEl = document.getElementById('wa-remote-audio');
                    if (audioEl && ev.streams[0]) audioEl.srcObject = ev.streams[0];
                };

                const offer = await waPeerConnection.createOffer();
                await waPeerConnection.setLocalDescription(offer);
                await new Promise(resolve => {
                    if (waPeerConnection.iceGatheringState === 'complete') return resolve();
                    const timer = setTimeout(resolve, 1500);
                    waPeerConnection.onicegatheringstatechange = () => {
                        if (waPeerConnection.iceGatheringState === 'complete') {
                            clearTimeout(timer);
                            resolve();
                        }
                    };
                });

                const res = await fetch('/api/dashboard/calls/outbound', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        to: cleanPhone,
                        caller_name: targetName || 'Customer',
                        sdp: waPeerConnection.localDescription.sdp
                    })
                });
                const data = await res.json();
                if (!data.success) {
                    alert('Outbound Call Failed: ' + (data.error || 'Ensure customer granted Call Permission first.'));
                    cleanupWebRtcCall();
                    return;
                }

                waActiveCall = { call_id: data.call_id, phone_number: cleanPhone, caller_name: targetName || 'Customer', direction: 'outbound', status: 'ringing' };
                document.getElementById('wa-call-state-label').textContent = 'Dialing on WhatsApp...';
                document.getElementById('wa-call-caller-name').textContent = targetName || 'Customer';
                document.getElementById('wa-call-caller-phone').textContent = '+' + cleanPhone;
                document.getElementById('wa-call-actions-ringing').classList.add('hidden');
                document.getElementById('wa-call-actions-active').classList.remove('hidden');
                document.getElementById('wa-call-popup').classList.remove('hidden');
                startCallTimer();
                fetchCallLogs();
            } catch (e) {
                alert('Call error: ' + e.message);
                cleanupWebRtcCall();
            }
        }

        function startOutboundWhatsAppCall() {
            if (!currentPhone) { alert('Open a chat first.'); return; }
            const activeConv = (allConversations || []).find(c => c.phone_number === currentPhone);
            initiateOutboundWhatsAppCall(currentPhone, activeConv ? activeConv.name : 'Customer');
        }

        function dialNumberFromCallsTab() {
            const val = document.getElementById('calls-dial-phone')?.value || '';
            initiateOutboundWhatsAppCall(val, 'Customer');
        }

        async function requestWhatsAppCallPermission(targetPhone) {
            const phone = (targetPhone || currentPhone || '').replace(/[^0-9]/g, '');
            if (!phone) { alert('Enter or select a customer phone number.'); return; }
            const res = await fetch('/api/dashboard/calls/permission', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ to: phone })
            });
            const data = await res.json();
            if (data.success) {
                alert('Call Permission request sent to +' + phone + ' on WhatsApp!');
                if (currentPhone) loadMessages(true);
            } else {
                alert('Failed to send permission request: ' + (data.error || 'Unknown error'));
            }
        }

        function askPermissionFromCallsTab() {
            const val = document.getElementById('calls-dial-phone')?.value || '';
            requestWhatsAppCallPermission(val);
        }

        function startCallTimer() {
            waCallSeconds = 0;
            const timerEl = document.getElementById('wa-call-timer');
            if (timerEl) { timerEl.textContent = '00:00'; timerEl.classList.remove('hidden'); }
            if (waCallTimerInterval) clearInterval(waCallTimerInterval);
            waCallTimerInterval = setInterval(() => {
                waCallSeconds++;
                const m = String(Math.floor(waCallSeconds / 60)).padStart(2, '0');
                const s = String(waCallSeconds % 60).padStart(2, '0');
                if (timerEl) timerEl.textContent = `${m}:${s}`;
            }, 1000);
        }

        function cleanupWebRtcCall() {
            if (waCallTimerInterval) { clearInterval(waCallTimerInterval); waCallTimerInterval = null; }
            if (waPeerConnection) { try { waPeerConnection.close(); } catch (e) {} waPeerConnection = null; }
            if (waLocalStream) { try { waLocalStream.getTracks().forEach(t => t.stop()); } catch (e) {} waLocalStream = null; }
            waActiveCall = null;
            const popup = document.getElementById('wa-call-popup');
            if (popup) popup.classList.add('hidden');
        }

        // ====================================================================
        // BULK META TEMPLATES & META PRODUCT CATALOG MANAGER
        // ====================================================================
        let activeMetaCatalogId = '';

        async function populateBroadcastMetaTemplates() {
            const sel = document.getElementById('broadcast-meta-template-select');
            if (!sel) return;
            try {
                const res = await fetch('/api/dashboard/meta-templates');
                if (!res.ok) return;
                const data = await res.json();
                const approved = data.templates || [];
                const opts = approved.map(t => {
                    const hasVar = (t.body_text || '').includes('{{1}}') ? '1' : '0';
                    return `<option value="${escapeHtml(t.name)}|${escapeHtml(t.language || 'en_US')}|${hasVar}">✅ ${escapeHtml(t.name)} (${escapeHtml(t.language || 'en_US')} • ${escapeHtml(t.category || 'TEMPLATE')})</option>`;
                }).join('');
                sel.innerHTML = '<option value="">-- Free-Text Message Below (₹0 inside 24h Free Window) --</option>' + opts;
            } catch (_) {}
        }

        async function fetchMetaCatalog() {
            const badge = document.getElementById('catalog-status-badge');
            const grid = document.getElementById('catalog-products-grid');
            if (badge) badge.textContent = 'Checking...';
            try {
                const res = await fetch('/api/dashboard/catalog');
                const data = await res.json();
                activeMetaCatalogId = data.active_catalog_id || '';
                if (badge) {
                    if (activeMetaCatalogId) {
                        badge.className = 'px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-200';
                        badge.textContent = `Catalog ID: ${activeMetaCatalogId}`;
                    } else {
                        badge.className = 'px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-100 text-amber-700 border border-amber-200';
                        badge.textContent = 'No Meta Catalog Yet';
                    }
                }
                if (!grid) return;
                const prods = data.products || [];
                if (!activeMetaCatalogId) {
                    grid.innerHTML = `<div class="col-span-full p-5 rounded-2xl bg-slate-50 border border-slate-200 text-xs text-slate-600">No Meta Product Catalog found yet for Business <code>${escapeHtml(data.business_id || '')}</code>. Click <b>Create Meta Catalog</b> above to create one!${data.error ? '<br><span class="text-red-500">' + escapeHtml(data.error) + '</span>' : ''}</div>`;
                    return;
                }
                if (prods.length === 0) {
                    grid.innerHTML = `<div class="col-span-full p-5 rounded-2xl bg-slate-50 border border-slate-200 text-xs text-slate-500">Catalog <code>${escapeHtml(activeMetaCatalogId)}</code> is connected, but has 0 products yet. Add your first printing product above!</div>`;
                    return;
                }
                grid.innerHTML = prods.map(p => `
                    <div class="bg-white border border-slate-200 rounded-2xl p-3.5 flex flex-col justify-between space-y-2 shadow-xs">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-extrabold text-sm text-slate-900 truncate">${escapeHtml(p.name)}</div>
                                <div class="text-xs font-bold text-emerald-700">${escapeHtml(p.price || '')}</div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">${escapeHtml(p.availability || 'in stock')}</span>
                        </div>
                        <p class="text-xs text-slate-600 line-clamp-2">${escapeHtml(p.description || '')}</p>
                        <div class="text-[10px] font-mono text-slate-400">SKU: ${escapeHtml(p.retailer_id || p.id)}</div>
                    </div>
                `).join('');
            } catch (e) {
                if (badge) badge.textContent = 'Error loading';
            }
        }

        async function createMetaCatalog() {
            const name = prompt('Enter Catalog Name for Meta Commerce Manager:', 'printingtask Print Catalog');
            if (!name) return;
            const res = await fetch('/api/dashboard/catalog/create', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ name })
            });
            const data = await res.json();
            if (data.success) {
                alert(`✅ Meta Catalog Created!\nCatalog ID: ${data.catalog_id}`);
                fetchMetaCatalog();
            } else {
                alert('Could not create catalog: ' + (data.error || 'Check Meta token commerce permissions'));
            }
        }

        async function handleAddCatalogProduct(e) {
            e.preventDefault();
            if (!activeMetaCatalogId) {
                alert('Please create or connect a Meta Catalog first (click Create Meta Catalog).');
                return;
            }
            const btn = document.getElementById('cat-add-prod-btn');
            if (btn) btn.disabled = true;
            try {
                const res = await fetch('/api/dashboard/catalog/product', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        catalog_id: activeMetaCatalogId,
                        name: document.getElementById('cat-prod-name').value.trim(),
                        price: document.getElementById('cat-prod-price').value,
                        description: document.getElementById('cat-prod-desc').value.trim(),
                        image_url: document.getElementById('cat-prod-img').value.trim()
                    })
                });
                const data = await res.json();
                if (data.success) {
                    alert('✅ Product added to Meta Catalog!');
                    document.getElementById('cat-prod-name').value = '';
                    document.getElementById('cat-prod-price').value = '';
                    document.getElementById('cat-prod-desc').value = '';
                    fetchMetaCatalog();
                } else {
                    alert('Failed to add product: ' + (data.error || 'Check catalog permissions'));
                }
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        async function sendWhatsAppCatalogToPhone() {
            const to = (document.getElementById('cat-send-phone')?.value || '').replace(/[^0-9]/g, '');
            if (!to) { alert('Enter a customer phone number.'); return; }
            const res = await fetch('/api/dashboard/catalog/send', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ to })
            });
            const data = await res.json();
            if (data.success) {
                alert('🛍️ WhatsApp Catalog sent to +' + to + '!');
            } else {
                alert('Catalog send failed: ' + (data.error || 'Ensure catalog is linked to WABA in Meta WhatsApp Manager'));
            }
        }

        // ====================================================================
        // PRINTING ORDER WORKFLOW BAR, MODALS, PIPELINE BOARD & TEAM ROLES
        // ====================================================================
        function renderChatOrderWorkflowBar(order) {
            const bar = document.getElementById('chat-order-workflow-bar');
            if (!bar) return;
            if (!currentPhone || !currentUser) {
                bar.classList.add('hidden');
                bar.innerHTML = '';
                return;
            }

            const role = currentUser.role || '';
            const isSalesOrAdmin = (role === 'superadmin' || role === 'sales');
            bar.classList.remove('hidden');

            if (!order || order.stage === 'completed' || order.stage === 'rejected') {
                if (!isSalesOrAdmin) {
                    bar.classList.add('hidden');
                    bar.innerHTML = '';
                    return;
                }
                const pillLabel = order
                    ? 'Sales Executive • Ready for New Order'
                    : 'Lead Inquiry (AI Requirement Gathering)';
                const helperTxt = order
                    ? 'Customer may be asking for a new poster/print — create a fresh order anytime'
                    : 'Create an order once customer requirements are ready';
                bar.innerHTML = `
                    <div class="flex items-center space-x-2 min-w-0">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-slate-100 text-slate-700 border border-slate-300 flex-shrink-0">
                            <i class="fas fa-user-tie mr-1"></i>${pillLabel}
                        </span>
                        <span class="text-[11px] text-slate-500 hidden sm:inline truncate">${helperTxt}</span>
                    </div>
                    <div class="flex items-center gap-1.5 flex-shrink-0">
                        <button type="button" onclick="openCreateOrderModal('${escapeHtml(currentPhone)}', '${escapeHtml(currentContactName)}')"
                                class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] shadow-xs transition flex items-center space-x-1">
                            <i class="fas fa-plus"></i><span>${order ? 'Create New Order' : 'Create Printing Order'}</span>
                        </button>
                        ${order ? `<button type="button" onclick="openOrderHistoryModal(${order.id})" title="View Past Order History" class="px-2 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-500 border border-slate-300 font-bold text-[11px]"><i class="fas fa-clock-rotate-left mr-1"></i>Last Order</button>` : ''}
                    </div>
                `;
                return;
            }

            const st = order.stage || 'pending_approval';
            const meta = order.stage_meta || { short_label: st, badge_class: 'bg-slate-100 text-slate-700 border-slate-300', icon: 'fa-tag' };
            const assignee = order.current_assignee_name ? `• Assigned: ${escapeHtml(order.current_assignee_name)}` : '';

            let actionsHtml = '';
            if (st === 'pending_approval' && isSalesOrAdmin) {
                actionsHtml += `<button type="button" onclick="approveOrderAction(${order.id})" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px]">✅ Approve &amp; Auto-Assign Designer</button>`;
                actionsHtml += `<button type="button" onclick="rejectOrderAction(${order.id})" class="px-2.5 py-1 rounded-lg bg-rose-100 hover:bg-rose-200 text-rose-700 font-bold text-[11px]">Reject</button>`;
            } else if (st === 'waiting_designer' && isSalesOrAdmin) {
                actionsHtml += `<span class="px-2 py-1 rounded-lg bg-orange-100 text-orange-800 font-bold text-[10px]">⏳ Queued for Free Designer</span>`;
            } else if (st === 'designing' && (isSalesOrAdmin || role === 'designer')) {
                actionsHtml += `<button type="button" onclick="sendDesignApprovalTemplate(${order.id})" class="px-2.5 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-[11px]">🎨 Send Final Design Approval Template</button>`;
                actionsHtml += `<button type="button" onclick="approveDesignToProductionAction(${order.id})" class="px-2.5 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-bold text-[11px]">Approved → Move to Production</button>`;
            } else if (st === 'design_approval_sent' && (isSalesOrAdmin || role === 'designer')) {
                actionsHtml += `<button type="button" onclick="approveDesignToProductionAction(${order.id})" class="px-2.5 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-bold text-[11px]">✅ Customer Approved → Production</button>`;
                actionsHtml += `<button type="button" onclick="sendDesignApprovalTemplate(${order.id})" class="px-2.5 py-1 rounded-lg bg-indigo-100 hover:bg-indigo-200 text-indigo-800 font-bold text-[11px]">Resend Approval</button>`;
            } else if (st === 'production' && (isSalesOrAdmin || role === 'production')) {
                if (order.design_file_url) {
                    actionsHtml += `<button type="button" onclick="openFilePreviewModal('${escapeHtml(order.design_file_url)}', '${escapeHtml(order.order_code)}_design', 'document')" class="px-2.5 py-1 rounded-lg bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold text-[11px]"><i class="fas fa-eye mr-1"></i>View Approved Design</button>`;
                }
                actionsHtml += `<button type="button" onclick="completeProductionAction(${order.id})" class="px-2.5 py-1 rounded-lg bg-cyan-600 hover:bg-cyan-700 text-white font-bold text-[11px]">🖨️ Printing Complete → Accounts</button>`;
            } else if (st === 'accounts' && (isSalesOrAdmin || role === 'accounts')) {
                actionsHtml += `<button type="button" onclick="openBillModal(${order.id})" class="px-2.5 py-1 rounded-lg bg-cyan-600 hover:bg-cyan-700 text-white font-bold text-[11px]">🧾 Create Bill &amp; Move to Dispatch</button>`;
            } else if (st === 'dispatch' && (isSalesOrAdmin || role === 'dispatch')) {
                actionsHtml += `<span class="px-2 py-1 rounded-lg bg-amber-100 text-amber-900 font-mono font-bold text-[10px]">Inv: ${escapeHtml(order.invoice_number || '-')} | Bill: ₹${order.final_bill_amount || 0} | Due: ₹${order.balance_due || 0}</span>`;
                actionsHtml += `<button type="button" onclick="openDispatchModal(${order.id})" class="px-2.5 py-1 rounded-lg bg-teal-600 hover:bg-teal-700 text-white font-bold text-[11px]">🚚 Dispatch / Complete Order</button>`;
            }

            actionsHtml += `<button type="button" onclick="sendOrderStatusAction(${order.id})" title="Send live order status message to customer" class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold text-[11px]"><i class="fas fa-circle-info mr-1"></i>Send Status</button>`;
            if (isSalesOrAdmin) {
                actionsHtml += `<button type="button" onclick="openEditOrderModal(${order.id})" title="Edit order specs, quantity, size, requirements or billing" class="px-2.5 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-bold text-[11px]"><i class="fas fa-pen-to-square mr-1"></i>Edit Order</button>`;
                actionsHtml += `<button type="button" onclick="openAssignOrderModal(${order.id})" title="Reassign or move order to Designer, Production, Accounts, or Dispatch" class="px-2.5 py-1 rounded-lg bg-purple-100 hover:bg-purple-200 text-purple-800 border border-purple-200 font-bold text-[11px]"><i class="fas fa-people-arrows mr-1"></i>Reassign</button>`;
            }
            actionsHtml += `<button type="button" onclick="openOrderHistoryModal(${order.id})" title="View Stage Timeline" class="px-2 py-1 rounded-lg bg-white hover:bg-slate-100 text-slate-600 border border-slate-300 font-bold text-[11px]"><i class="fas fa-clock-rotate-left mr-1"></i>Timeline</button>`;

            bar.innerHTML = `
                <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                    <span class="font-mono font-extrabold text-[11px] text-slate-900 bg-white px-2 py-0.5 rounded-lg border border-slate-200">${escapeHtml(order.order_code)}</span>
                    <span class="font-bold text-slate-800 truncate max-w-[180px]" title="${escapeHtml(order.title)}">${escapeHtml(order.title)}</span>
                    <span class="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold border ${meta.badge_class}">
                        <i class="fas ${meta.icon} text-[9px]"></i>
                        <span>${escapeHtml(meta.label)}</span>
                    </span>
                    ${assignee ? `<span class="text-[11px] font-semibold text-slate-600">${assignee}</span>` : ''}
                </div>
                <div class="flex flex-wrap items-center gap-1.5">${actionsHtml}</div>
            `;
        }

        function openCreateOrderModal(phone = '', custName = '') {
            const now = new Date();
            const localToday = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
            document.getElementById('ord-phone').value = phone || currentPhone || '';
            document.getElementById('ord-cust-name').value = custName || currentContactName || '';
            document.getElementById('ord-title').value = '';
            document.getElementById('ord-qty').value = '';
            document.getElementById('ord-size').value = '';
            document.getElementById('ord-est').value = '0';
            document.getElementById('ord-reqs').value = '';
            const dueEl = document.getElementById('ord-due');
            if (dueEl) {
                dueEl.value = localToday;
                dueEl.min = localToday;
            }
            document.getElementById('ord-approve-now').checked = false;
            document.getElementById('order-create-modal')?.classList.remove('hidden');
        }
        function closeCreateOrderModal() { document.getElementById('order-create-modal')?.classList.add('hidden'); }

        async function handleCreateOrderSubmit(e) {
            e.preventDefault();
            const btn = document.getElementById('ord-create-btn');
            if (btn) btn.disabled = true;
            try {
                const payload = {
                    phone_number: document.getElementById('ord-phone').value.trim(),
                    customer_name: document.getElementById('ord-cust-name').value.trim(),
                    title: document.getElementById('ord-title').value.trim(),
                    service_type: document.getElementById('ord-service').value,
                    quantity: document.getElementById('ord-qty').value.trim(),
                    size_specs: document.getElementById('ord-size').value.trim(),
                    estimated_amount: Number(document.getElementById('ord-est').value || 0),
                    priority: document.getElementById('ord-priority').value,
                    due_date: document.getElementById('ord-due').value,
                    requirements: document.getElementById('ord-reqs').value.trim(),
                    approve_immediately: !!document.getElementById('ord-approve-now').checked
                };
                const res = await fetch('/api/dashboard/orders/create', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    closeCreateOrderModal();
                    alert(`✅ ${data.message}`);
                    await fetchData(true);
                    if (activeTab === 'orders') fetchOrders();
                } else {
                    alert('❌ ' + (data.error || data.message || 'Could not create order'));
                }
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        async function approveOrderAction(orderId, designerId = null) {
            const res = await fetch('/api/dashboard/orders/approve', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_id: orderId, designer_id: designerId, notify_customer: true })
            });
            const data = await res.json();
            if (res.ok && data.success) {
                alert(`✅ ${data.message}`);
                await fetchData(true);
                if (activeTab === 'orders') fetchOrders();
            } else {
                alert('❌ ' + (data.error || 'Could not approve order'));
            }
        }

        async function rejectOrderAction(orderId) {
            const reason = prompt('Enter reason for declining this order:', 'Declined after sales review');
            if (reason === null) return;
            const notify = confirm('Notify customer on WhatsApp about this rejection?');
            const res = await fetch('/api/dashboard/orders/reject', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_id: orderId, reason, notify_customer: notify })
            });
            const data = await res.json();
            if (res.ok && data.success) {
                alert('Order marked rejected.');
                await fetchData(true);
                if (activeTab === 'orders') fetchOrders();
            } else {
                alert('❌ ' + (data.error || 'Could not reject order'));
            }
        }

        function findOrderById(orderId) {
            const idNum = Number(orderId);
            if (activeChatOrder && Number(activeChatOrder.id) === idNum) return activeChatOrder;
            const fromList = (allOrders || []).find(o => Number(o.id) === idNum);
            if (fromList) return fromList;
            const convMatch = (allConversations || []).find(c => c.active_order && Number(c.active_order.id) === idNum);
            return convMatch ? convMatch.active_order : null;
        }

        function openEditOrderModal(orderId) {
            const role = currentUser?.role || '';
            if (!['superadmin', 'sales'].includes(role)) {
                alert('❌ Only Sales Executive or Superadmin can edit orders.');
                return;
            }
            const ord = findOrderById(orderId);
            if (!ord) {
                alert('Order details not loaded yet — please refresh and try again.');
                return;
            }
            const canBillDisp = ['superadmin', 'sales'].includes(role);
            document.getElementById('edit-order-id').value = String(ord.id);
            const codeBadge = document.getElementById('edit-order-code-badge');
            if (codeBadge) codeBadge.textContent = `${ord.order_code || ''} • ${(ord.stage_meta && ord.stage_meta.short_label) || ord.stage || ''}`;
            document.getElementById('edit-ord-phone').value = ord.phone_number || '';
            document.getElementById('edit-ord-cust-name').value = ord.customer_name || '';
            document.getElementById('edit-ord-title').value = ord.title || '';

            const svcSel = document.getElementById('edit-ord-service');
            if (svcSel) {
                const svc = ord.service_type || 'General Printing';
                if (!Array.from(svcSel.options).some(opt => opt.value === svc)) {
                    const opt = document.createElement('option');
                    opt.value = svc;
                    opt.textContent = svc;
                    svcSel.appendChild(opt);
                }
                svcSel.value = svc;
            }

            document.getElementById('edit-ord-qty').value = ord.quantity || '';
            document.getElementById('edit-ord-size').value = ord.size_specs || '';
            document.getElementById('edit-ord-est').value = String(ord.estimated_amount ?? 0);
            document.getElementById('edit-ord-priority').value = ord.priority || 'normal';
            document.getElementById('edit-ord-due').value = ord.due_date || '';
            document.getElementById('edit-ord-reqs').value = ord.requirements || '';

            const billBox = document.getElementById('edit-ord-billing-dispatch-box');
            if (billBox) billBox.classList.toggle('hidden', !canBillDisp);
            document.getElementById('edit-ord-final-bill').value = String(ord.final_bill_amount ?? 0);
            document.getElementById('edit-ord-advance').value = String(ord.advance_paid ?? 0);
            document.getElementById('edit-ord-balance').value = String(ord.balance_due ?? 0);
            document.getElementById('edit-ord-invoice').value = ord.invoice_number || '';
            document.getElementById('edit-ord-bill-status').value = ord.bill_status || 'unbilled';
            document.getElementById('edit-ord-tracking').value = ord.dispatch_tracking || '';
            document.getElementById('edit-ord-address').value = ord.delivery_address || '';

            document.getElementById('edit-ord-notes').value = '';
            document.getElementById('edit-ord-notify').checked = false;
            document.getElementById('order-edit-modal')?.classList.remove('hidden');
        }
        function closeEditOrderModal() { document.getElementById('order-edit-modal')?.classList.add('hidden'); }

        function recalcEditOrderBalance() {
            const tot = Number(document.getElementById('edit-ord-final-bill')?.value || 0);
            const adv = Number(document.getElementById('edit-ord-advance')?.value || 0);
            const balEl = document.getElementById('edit-ord-balance');
            if (balEl) balEl.value = Math.max(0, tot - adv).toFixed(2);
        }

        async function handleEditOrderSubmit(e) {
            e.preventDefault();
            const role = currentUser?.role || '';
            if (!['superadmin', 'sales'].includes(role)) {
                alert('❌ Only Sales Executive or Superadmin can edit orders.');
                return;
            }
            const btn = document.getElementById('ord-edit-save-btn');
            if (btn) btn.disabled = true;
            try {
                const payload = {
                    order_id: Number(document.getElementById('edit-order-id').value),
                    customer_name: document.getElementById('edit-ord-cust-name').value.trim(),
                    title: document.getElementById('edit-ord-title').value.trim(),
                    service_type: document.getElementById('edit-ord-service').value,
                    quantity: document.getElementById('edit-ord-qty').value.trim(),
                    size_specs: document.getElementById('edit-ord-size').value.trim(),
                    estimated_amount: Number(document.getElementById('edit-ord-est').value || 0),
                    priority: document.getElementById('edit-ord-priority').value,
                    due_date: document.getElementById('edit-ord-due').value,
                    requirements: document.getElementById('edit-ord-reqs').value.trim(),
                    edit_notes: document.getElementById('edit-ord-notes').value.trim(),
                    notify_customer: !!document.getElementById('edit-ord-notify').checked
                };
                if (['superadmin', 'sales'].includes(role)) {
                    payload.final_bill_amount = Number(document.getElementById('edit-ord-final-bill').value || 0);
                    payload.advance_paid = Number(document.getElementById('edit-ord-advance').value || 0);
                    payload.balance_due = Number(document.getElementById('edit-ord-balance').value || 0);
                    payload.invoice_number = document.getElementById('edit-ord-invoice').value.trim();
                    payload.bill_status = document.getElementById('edit-ord-bill-status').value;
                    payload.dispatch_tracking = document.getElementById('edit-ord-tracking').value.trim();
                    payload.delivery_address = document.getElementById('edit-ord-address').value.trim();
                }

                const res = await fetch('/api/dashboard/orders/update', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json().catch(() => ({}));
                if (res.ok && data.success) {
                    closeEditOrderModal();
                    alert(`✅ ${data.message}`);
                    await fetchData(true);
                    if (activeTab === 'orders') fetchOrders();
                } else {
                    alert('❌ ' + (data.error || data.message || 'Could not update order'));
                }
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        async function sendOrderStatusAction(orderId) {
            const ord = findOrderById(orderId);
            if (!confirm(`Send live DB order status summary for ${ord ? ord.order_code : 'this order'} to customer on WhatsApp?`)) return;
            const res = await fetch('/api/dashboard/orders/send-status', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_id: Number(orderId), lang: 'en', send_via_meta: true })
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.success) {
                alert(`✅ Live order status sent to customer!${data.meta_sent ? '' : ' (Recorded locally)'}`);
                await fetchData(true);
            } else {
                alert('❌ ' + (data.error || 'Could not send live order status'));
            }
        }

        async function openAssignOrderModal(orderId, defaultRole = '') {
            const currentRole = currentUser?.role || '';
            if (!['superadmin', 'sales'].includes(currentRole)) {
                alert('❌ Only Sales Executive or Superadmin can assign or reassign staff.');
                return;
            }
            const ord = findOrderById(orderId);
            let roleToPick = defaultRole;
            if (!roleToPick && ord) {
                const st = ord.stage || '';
                if (['production'].includes(st)) roleToPick = 'production';
                else if (st === 'accounts') roleToPick = 'accounts';
                else if (st === 'dispatch') roleToPick = 'dispatch';
                else roleToPick = 'designer';
            }
            if (!roleToPick) roleToPick = 'designer';

            document.getElementById('assign-order-id').value = String(orderId);
            document.getElementById('assign-role').value = roleToPick;
            const sumEl = document.getElementById('assign-order-summary');
            if (sumEl) {
                sumEl.textContent = ord
                    ? `${ord.order_code} • ${ord.title} (${(ord.stage_meta && ord.stage_meta.short_label) || ord.stage})`
                    : '';
            }
            const notesEl = document.getElementById('assign-notes');
            if (notesEl) notesEl.value = '';
            if (!teamUsers || teamUsers.length === 0) await fetchTeamUsers();
            populateAssignUserDropdown();
            document.getElementById('order-assign-modal')?.classList.remove('hidden');
        }
        function closeAssignOrderModal() { document.getElementById('order-assign-modal')?.classList.add('hidden'); }

        function populateAssignUserDropdown() {
            const role = document.getElementById('assign-role')?.value || 'designer';
            const sel = document.getElementById('assign-user-id');
            if (!sel) return;
            const list = (teamUsers || []).filter(u => u.role === role && u.is_active);
            if (list.length === 0) {
                sel.innerHTML = `<option value="">No active ${role} users found</option>`;
                return;
            }
            sel.innerHTML = list.map(u => {
                const statusTxt = u.is_free ? `🟢 Free (${u.active_order_count}/${u.max_concurrent_orders})` : `🔴 Busy (${u.active_order_count}/${u.max_concurrent_orders})`;
                return `<option value="${u.id}">${escapeHtml(u.name)} — ${statusTxt}</option>`;
            }).join('');
        }

        async function handleAssignOrderSubmit(e) {
            e.preventDefault();
            const currentRole = currentUser?.role || '';
            if (!['superadmin', 'sales'].includes(currentRole)) {
                alert('❌ Only Sales Executive or Superadmin can assign or reassign staff.');
                return;
            }
            const payload = {
                order_id: Number(document.getElementById('assign-order-id').value),
                role: document.getElementById('assign-role').value,
                user_id: Number(document.getElementById('assign-user-id').value),
                notes: (document.getElementById('assign-notes')?.value || '').trim(),
                move_stage: !!document.getElementById('assign-move-stage').checked,
                notify_customer: !!document.getElementById('assign-notify-cust').checked
            };
            const res = await fetch('/api/dashboard/orders/assign', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (res.ok && data.success) {
                closeAssignOrderModal();
                const autoCnt = Array.isArray(data.auto_assigned_next) ? data.auto_assigned_next.length : 0;
                alert(`✅ ${data.message}${autoCnt > 0 ? `\n✨ ${autoCnt} queued order(s) auto-assigned to free designer.` : ''}`);
                await fetchData(true);
                if (activeTab === 'orders') fetchOrders();
            } else {
                alert('❌ ' + (data.error || 'Assignment failed'));
            }
        }

        async function sendDesignApprovalTemplate(orderId) {
            if (!confirm('Send Final Design Approval template (with Approve / Need Changes buttons) to customer on WhatsApp?')) return;
            const res = await fetch('/api/dashboard/orders/send-design-approval', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_id: orderId })
            });
            const data = await res.json();
            if (res.ok && data.success) {
                alert(`✅ ${data.message}`);
                await fetchData(true);
                if (activeTab === 'orders') fetchOrders();
            } else {
                alert('❌ ' + (data.error || 'Could not send design approval'));
            }
        }

        async function approveDesignToProductionAction(orderId) {
            if (!confirm('Confirm final design is approved and move order to Printing & Production? (Note: Chat will transfer to Production team.)')) return;
            const res = await fetch('/api/dashboard/orders/approve-design', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_id: orderId, notes: 'Design approved — moved to Production' })
            });
            const data = await res.json();
            if (res.ok && data.success) {
                const autoCount = data.order && Array.isArray(data.order.auto_assigned_next) ? data.order.auto_assigned_next.length : 0;
                alert(`✅ ${data.message}${autoCount > 0 ? `\n✨ ${autoCount} queued waiting order(s) auto-assigned to free designer!` : ''}`);
                await fetchData(true);
                if (activeTab === 'orders') fetchOrders();
            } else {
                alert('❌ ' + (data.error || 'Could not move to production'));
            }
        }

        async function completeProductionAction(orderId) {
            const notes = prompt('Printing notes (optional):', 'Printing & finishing completed cleanly');
            if (notes === null) return;
            const res = await fetch('/api/dashboard/orders/production-complete', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_id: orderId, notes, notify_customer: true })
            });
            const data = await res.json();
            if (res.ok && data.success) {
                alert(`✅ ${data.message}`);
                await fetchData(true);
                if (activeTab === 'orders') fetchOrders();
            } else {
                alert('❌ ' + (data.error || 'Could not complete production'));
            }
        }

        function openBillModal(orderId) {
            const ord = (activeChatOrder && activeChatOrder.id === orderId) ? activeChatOrder : (allOrders || []).find(o => o.id === orderId);
            document.getElementById('bill-order-id').value = String(orderId);
            document.getElementById('bill-invoice-no').value = (ord && ord.invoice_number) ? ord.invoice_number : `INV-${new Date().toISOString().slice(0,10).replace(/-/g,'')}-${orderId}`;
            const est = ord ? (ord.final_bill_amount || ord.estimated_amount || 0) : 0;
            const adv = ord ? (ord.advance_paid || 0) : 0;
            document.getElementById('bill-total').value = String(est);
            document.getElementById('bill-advance').value = String(adv);
            recalcBillBalance();
            document.getElementById('order-bill-modal')?.classList.remove('hidden');
        }
        function closeBillModal() { document.getElementById('order-bill-modal')?.classList.add('hidden'); }
        function recalcBillBalance() {
            const tot = Number(document.getElementById('bill-total')?.value || 0);
            const adv = Number(document.getElementById('bill-advance')?.value || 0);
            const bal = Math.max(0, tot - adv);
            const balEl = document.getElementById('bill-balance');
            if (balEl) balEl.value = bal.toFixed(2);
        }

        async function handleSendBillSubmit(e) {
            e.preventDefault();
            const payload = {
                order_id: Number(document.getElementById('bill-order-id').value),
                invoice_number: document.getElementById('bill-invoice-no').value.trim(),
                final_bill_amount: Number(document.getElementById('bill-total').value || 0),
                advance_paid: Number(document.getElementById('bill-advance').value || 0),
                balance_due: Number(document.getElementById('bill-balance').value || 0),
                bill_status: document.getElementById('bill-status').value,
                notes: document.getElementById('bill-notes').value.trim(),
                notify_customer: !!document.getElementById('bill-notify-cust').checked
            };
            const res = await fetch('/api/dashboard/orders/send-bill', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (res.ok && data.success) {
                closeBillModal();
                alert(`✅ ${data.message}`);
                await fetchData(true);
                if (activeTab === 'orders') fetchOrders();
            } else {
                alert('❌ ' + (data.error || 'Could not save bill'));
            }
        }

        function openDispatchModal(orderId) {
            const ord = (activeChatOrder && activeChatOrder.id === orderId) ? activeChatOrder : (allOrders || []).find(o => o.id === orderId);
            document.getElementById('disp-order-id').value = String(orderId);
            document.getElementById('disp-tracking').value = (ord && ord.dispatch_tracking) ? ord.dispatch_tracking : '';
            document.getElementById('disp-address').value = (ord && ord.delivery_address) ? ord.delivery_address : '';
            document.getElementById('disp-notes').value = '';
            document.getElementById('order-dispatch-modal')?.classList.remove('hidden');
        }
        function closeDispatchModal() { document.getElementById('order-dispatch-modal')?.classList.add('hidden'); }

        async function handleDispatchSubmit(e) {
            e.preventDefault();
            const markComplete = document.getElementById('disp-mark-complete')?.value === '1';
            const payload = {
                order_id: Number(document.getElementById('disp-order-id').value),
                dispatch_tracking: document.getElementById('disp-tracking').value.trim(),
                delivery_address: document.getElementById('disp-address').value.trim(),
                notes: document.getElementById('disp-notes').value.trim(),
                mark_complete: markComplete,
                notify_customer: true
            };
            const res = await fetch('/api/dashboard/orders/dispatch-handover', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (res.ok && data.success) {
                closeDispatchModal();
                alert(`✅ ${data.message}`);
                await fetchData(true);
                if (activeTab === 'orders') fetchOrders();
            } else {
                alert('❌ ' + (data.error || 'Could not update dispatch'));
            }
        }

        async function openOrderHistoryModal(orderId) {
            const modal = document.getElementById('order-history-modal');
            const timeline = document.getElementById('order-history-timeline');
            if (!modal || !timeline) return;
            timeline.innerHTML = `<div class="p-6 text-center text-slate-400">Loading timeline...</div>`;
            modal.classList.remove('hidden');

            const res = await fetch(`/api/dashboard/orders/history?order_id=${orderId}`);
            const data = await res.json();
            if (!res.ok || !data.success) {
                timeline.innerHTML = `<div class="p-4 text-red-600 font-bold">${escapeHtml(data.error || 'Failed to load history')}</div>`;
                return;
            }
            const o = data.order || {};
            document.getElementById('history-modal-title').textContent = `${o.order_code || 'Order'} — Stage Timeline`;
            document.getElementById('history-modal-sub').textContent = `${o.title || ''} (${o.customer_name || ''})`;

            const hist = data.history || [];
            if (hist.length === 0) {
                timeline.innerHTML = `<div class="p-4 text-slate-400 text-center">No stage events logged yet.</div>`;
                return;
            }
            timeline.innerHTML = hist.map(h => `
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-extrabold text-slate-900">${escapeHtml((h.from_stage || 'start') + ' → ' + h.to_stage)}</span>
                        <span class="text-[10px] font-mono text-slate-400">${escapeHtml(h.created_at || '')}</span>
                    </div>
                    <div class="text-[11px] text-slate-600">${escapeHtml(h.notes || h.action_type || '')}</div>
                    <div class="text-[10px] text-slate-500 font-semibold">By: ${escapeHtml(h.actor_name || 'System')} (${escapeHtml(h.actor_role || 'system')})</div>
                </div>
            `).join('');
        }
        function closeOrderHistoryModal() { document.getElementById('order-history-modal')?.classList.add('hidden'); }

        async function fetchOrders() {
            try {
                const res = await fetch('/api/dashboard/orders');
                if (!res.ok) return;
                const data = await res.json();
                allOrders = data.orders || [];
                ordersDesignersPool = data.free_designers || [];
                renderOrdersPipeline(data.stage_counts || {});
            } catch (err) {
                console.error('Orders fetch error:', err);
            }
        }

        function setOrdersStageFilter(stage) {
            currentOrdersStageFilter = stage || 'all';
            renderOrdersPipeline();
        }

        function handleOrdersSearch() {
            currentOrdersSearchQuery = (document.getElementById('orders-search-input')?.value || '').trim().toLowerCase();
            renderOrdersPipeline();
        }

        function clearOrdersSearch() {
            const inp = document.getElementById('orders-search-input');
            if (inp) {
                inp.value = '';
                inp.focus();
            }
            currentOrdersSearchQuery = '';
            renderOrdersPipeline();
        }

        function openChatFromOrder(phone, name) {
            switchTab('chats');
            selectChat(phone, name, 'whatsapp');
        }

        function renderOrdersPipeline(stageCounts = null) {
            const strip = document.getElementById('orders-designers-strip');
            const badges = document.getElementById('orders-designers-badges');
            const summaryEl = document.getElementById('orders-stage-summary');
            const listEl = document.getElementById('orders-pipeline-list');
            const countEl = document.getElementById('orders-search-count');
            const clearBtn = document.getElementById('orders-search-clear-btn');
            const searchInp = document.getElementById('orders-search-input');
            const role = currentUser?.role || '';
            const isSalesOrAdmin = (role === 'superadmin' || role === 'sales');

            if (searchInp) {
                currentOrdersSearchQuery = (searchInp.value || '').trim().toLowerCase();
            }
            if (clearBtn) {
                clearBtn.classList.toggle('hidden', currentOrdersSearchQuery.length === 0);
            }

            const searchedOrders = currentOrdersSearchQuery
                ? (allOrders || []).filter(o => {
                    const m = o.stage_meta || {};
                    const hay = [
                        o.order_code,
                        o.customer_name,
                        o.phone_number,
                        o.title,
                        o.service_type,
                        o.quantity,
                        o.size_specs,
                        o.requirements,
                        o.invoice_number,
                        o.dispatch_tracking,
                        o.delivery_address,
                        o.stage,
                        m.label,
                        m.short_label,
                        o.sales_name,
                        o.designer_name,
                        o.production_name,
                        o.accounts_name,
                        o.dispatch_name,
                        o.current_assignee_name
                    ].filter(Boolean).join(' ').toLowerCase();
                    return hay.includes(currentOrdersSearchQuery);
                })
                : (allOrders || []);

            if (strip && badges) {
                if (isSalesOrAdmin && ordersDesignersPool.length > 0) {
                    strip.classList.remove('hidden');
                    badges.innerHTML = ordersDesignersPool.map(d => `
                        <span class="px-2.5 py-1 rounded-xl border text-[11px] font-bold ${d.is_free ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-amber-50 text-amber-800 border-amber-300'}">
                            ${d.is_free ? '🟢 Free' : '🔴 Busy'}: ${escapeHtml(d.name)} (${d.active_order_count}/${d.max_concurrent_orders})
                        </span>
                    `).join('');
                } else {
                    strip.classList.add('hidden');
                }
            }

            if (summaryEl) {
                const stages = [
                    { key: 'all', label: 'All Visible' },
                    { key: 'pending_approval', label: 'Pending Approval' },
                    { key: 'waiting_designer', label: 'Wait Designer' },
                    { key: 'designing', label: 'Designing' },
                    { key: 'design_approval_sent', label: 'Approval Sent' },
                    { key: 'production', label: 'Production' },
                    { key: 'accounts', label: 'Accounts' },
                    { key: 'dispatch', label: 'Dispatch' },
                    { key: 'completed', label: 'Completed' }
                ];
                summaryEl.innerHTML = stages.map(s => {
                    const cnt = s.key === 'all' ? searchedOrders.length : searchedOrders.filter(o => o.stage === s.key).length;
                    const active = currentOrdersStageFilter === s.key;
                    return `<button type="button" onclick="setOrdersStageFilter('${s.key}')" class="px-3 py-1.5 rounded-xl font-bold border transition ${active ? 'bg-slate-900 text-white border-slate-900' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'}">${s.label} (${cnt})</button>`;
                }).join('');
            }

            const visible = currentOrdersStageFilter === 'all'
                ? searchedOrders
                : searchedOrders.filter(o => o.stage === currentOrdersStageFilter);

            if (countEl) {
                countEl.textContent = currentOrdersSearchQuery
                    ? `${visible.length} of ${(allOrders || []).length} orders`
                    : `${visible.length} orders`;
            }

            if (!listEl) return;

            if (visible.length === 0) {
                listEl.innerHTML = `<div class="col-span-full p-8 text-center text-slate-400 text-xs">${currentOrdersSearchQuery ? `No orders matching "${escapeHtml(currentOrdersSearchQuery)}".` : 'No printing orders visible in this stage for your role.'}</div>`;
                return;
            }

            listEl.innerHTML = visible.map(o => {
                const m = o.stage_meta || {};
                const isLocked = (o.stage === 'completed' || o.stage === 'rejected');
                let btns = `<button type="button" onclick="openChatFromOrder('${escapeHtml(o.phone_number)}', '${escapeHtml(o.customer_name)}')" class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold text-[11px]"><i class="fas fa-comments mr-1"></i>Open Chat</button>`;
                if (isLocked) {
                    if (isSalesOrAdmin) {
                        btns += `<button type="button" onclick="openCreateOrderModal('${escapeHtml(o.phone_number)}', '${escapeHtml(o.customer_name)}')" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px]"><i class="fas fa-plus mr-1"></i>New Order</button>`;
                    }
                    btns += `<span class="px-2 py-1 rounded-lg bg-slate-100 text-slate-500 border border-slate-200 font-bold text-[10px]"><i class="fas fa-lock mr-1"></i>Locked</span>`;
                } else {
                    if (o.stage === 'pending_approval' && isSalesOrAdmin) {
                        btns += `<button type="button" onclick="approveOrderAction(${o.id})" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px]">Approve &amp; Auto-Assign</button>`;
                    } else if (o.stage === 'waiting_designer' && isSalesOrAdmin) {
                        btns += `<button type="button" onclick="openAssignOrderModal(${o.id}, 'designer')" class="px-2.5 py-1 rounded-lg bg-purple-600 text-white font-bold text-[11px]">Assign Designer</button>`;
                    } else if (o.stage === 'designing' && (isSalesOrAdmin || role === 'designer')) {
                        btns += `<button type="button" onclick="sendDesignApprovalTemplate(${o.id})" class="px-2.5 py-1 rounded-lg bg-indigo-600 text-white font-bold text-[11px]">Send Design Approval</button>`;
                    } else if (o.stage === 'design_approval_sent' && (isSalesOrAdmin || role === 'designer')) {
                        btns += `<button type="button" onclick="approveDesignToProductionAction(${o.id})" class="px-2.5 py-1 rounded-lg bg-blue-600 text-white font-bold text-[11px]">Move to Production</button>`;
                    } else if (o.stage === 'production' && (isSalesOrAdmin || role === 'production')) {
                        btns += `<button type="button" onclick="completeProductionAction(${o.id})" class="px-2.5 py-1 rounded-lg bg-cyan-600 text-white font-bold text-[11px]">Complete Production</button>`;
                    } else if (o.stage === 'accounts' && (isSalesOrAdmin || role === 'accounts')) {
                        btns += `<button type="button" onclick="openBillModal(${o.id})" class="px-2.5 py-1 rounded-lg bg-cyan-600 text-white font-bold text-[11px]">Create &amp; Send Bill</button>`;
                    } else if (o.stage === 'dispatch' && (isSalesOrAdmin || role === 'dispatch')) {
                        btns += `<button type="button" onclick="openDispatchModal(${o.id})" class="px-2.5 py-1 rounded-lg bg-teal-600 text-white font-bold text-[11px]">Dispatch / Complete</button>`;
                    }
                    if (isSalesOrAdmin) {
                        btns += `<button type="button" onclick="openEditOrderModal(${o.id})" class="px-2.5 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-bold text-[11px]"><i class="fas fa-pen-to-square mr-1"></i>Edit</button>`;
                        btns += `<button type="button" onclick="openAssignOrderModal(${o.id})" class="px-2.5 py-1 rounded-lg bg-purple-100 hover:bg-purple-200 text-purple-800 border border-purple-200 font-bold text-[11px]"><i class="fas fa-people-arrows mr-1"></i>Reassign</button>`;
                    }
                    btns += `<button type="button" onclick="sendOrderStatusAction(${o.id})" class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold text-[11px]"><i class="fas fa-circle-info mr-1"></i>Status</button>`;
                }
                btns += `<button type="button" onclick="openOrderHistoryModal(${o.id})" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[11px]">Timeline</button>`;

                return `
                    <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/50 space-y-2.5 text-xs">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="flex items-center space-x-2">
                                    <span class="font-mono font-extrabold text-slate-900">${escapeHtml(o.order_code)}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border ${m.badge_class || 'bg-slate-100 text-slate-700'}">${escapeHtml(m.label || o.stage)}</span>
                                </div>
                                <h4 class="font-extrabold text-slate-900 text-sm mt-1">${escapeHtml(o.title)}</h4>
                                <p class="text-[11px] text-slate-500">${escapeHtml(o.customer_name)} • <span class="font-mono">${escapeHtml(o.phone_number)}</span></p>
                            </div>
                            <div class="text-right font-mono text-[11px] text-slate-600">
                                ${o.final_bill_amount > 0 ? `<div class="font-extrabold text-cyan-800">Bill: ₹${o.final_bill_amount}</div>` : (o.estimated_amount > 0 ? `<div>Est: ₹${o.estimated_amount}</div>` : '')}
                                ${o.priority === 'urgent' ? `<span class="text-[9px] font-extrabold px-1.5 py-0.5 rounded bg-red-100 text-red-700">URGENT</span>` : ''}
                            </div>
                        </div>
                        <div class="text-[11px] text-slate-600 space-y-0.5">
                            <div><strong>Specs:</strong> ${escapeHtml(o.service_type)}${o.size_specs ? ' • ' + escapeHtml(o.size_specs) : ''}${o.quantity ? ' • Qty: ' + escapeHtml(o.quantity) : ''}</div>
                            ${o.requirements ? `<div class="line-clamp-2 text-slate-500">${escapeHtml(o.requirements)}</div>` : ''}
                            <div class="text-slate-500"><strong>Owner:</strong> ${escapeHtml(o.current_assignee_name || 'Sales / Unassigned')}</div>
                        </div>
                        <div class="flex flex-wrap gap-1.5 pt-2 border-t border-slate-200/70">${btns}</div>
                    </div>
                `;
            }).join('');
        }

        async function fetchTeamUsers() {
            try {
                const res = await fetch('/api/dashboard/users');
                if (!res.ok) return;
                const data = await res.json();
                teamUsers = data.users || [];
                renderTeamUsers();
            } catch (err) {
                console.error('Team fetch error:', err);
            }
        }

        function renderTeamUsers() {
            const tbody = document.getElementById('team-users-tbody');
            if (!tbody) return;
            if (!teamUsers || teamUsers.length === 0) {
                tbody.innerHTML = `<tr><td colspan="5" class="p-6 text-center text-slate-400">No staff accounts found.</td></tr>`;
                return;
            }
            tbody.innerHTML = teamUsers.map(u => {
                const availPill = !u.is_active
                    ? `<span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 font-bold text-[10px]">Disabled</span>`
                    : (u.is_free
                        ? `<span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300 font-extrabold text-[10px]">🟢 Free (${u.active_order_count}/${u.max_concurrent_orders})</span>`
                        : `<span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 font-extrabold text-[10px]">🔴 Busy (${u.active_order_count}/${u.max_concurrent_orders})</span>`);
                return `
                    <tr>
                        <td class="p-3">
                            <div class="font-extrabold text-slate-900">${escapeHtml(u.name)}</div>
                            <div class="text-[11px] font-mono text-slate-500">${escapeHtml(u.email)}</div>
                        </td>
                        <td class="p-3">
                            <span class="px-2 py-0.5 rounded-lg bg-slate-100 text-slate-800 font-extrabold uppercase text-[10px]">${escapeHtml(u.role)}</span>
                        </td>
                        <td class="p-3">${availPill}</td>
                        <td class="p-3 font-mono font-bold">${u.max_concurrent_orders}</td>
                        <td class="p-3 text-right space-x-1">
                            <button type="button" onclick="toggleUserAvailabilityAdmin(${u.id}, ${u.is_available ? 'true' : 'false'})" class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[11px]">${u.is_available ? 'Set Busy' : 'Set Free'}</button>
                            <button type="button" onclick='openTeamUserModal(${JSON.stringify(u).replace(/'/g, "&#39;")})' class="px-2 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 font-bold text-[11px]">Edit</button>
                            ${currentUser && Number(currentUser.id) !== Number(u.id) ? `<button type="button" onclick="deleteTeamUser(${u.id}, '${escapeHtml(u.name)}')" class="px-2 py-1 rounded-lg bg-red-50 hover:bg-red-100 text-red-600 font-bold text-[11px]">Delete</button>` : ''}
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function openTeamUserModal(userObj = null) {
            document.getElementById('team-modal-title').textContent = userObj ? 'Edit Team Account' : 'Add Team Account';
            document.getElementById('team-user-id').value = userObj ? String(userObj.id) : '';
            document.getElementById('team-user-name').value = userObj ? (userObj.name || '') : '';
            document.getElementById('team-user-email').value = userObj ? (userObj.email || '') : '';
            document.getElementById('team-user-role').value = userObj ? (userObj.role || 'sales') : 'designer';
            document.getElementById('team-user-pass').value = '';
            document.getElementById('team-user-pass').required = !userObj;
            document.getElementById('team-user-max').value = userObj ? String(userObj.max_concurrent_orders || 1) : '1';
            document.getElementById('team-user-avail').checked = userObj ? !!userObj.is_available : true;
            document.getElementById('team-user-active').checked = userObj ? !!userObj.is_active : true;
            document.getElementById('team-user-modal')?.classList.remove('hidden');
        }
        function closeTeamUserModal() { document.getElementById('team-user-modal')?.classList.add('hidden'); }

        async function handleTeamUserSubmit(e) {
            e.preventDefault();
            const uid = document.getElementById('team-user-id').value;
            const payload = {
                name: document.getElementById('team-user-name').value.trim(),
                email: document.getElementById('team-user-email').value.trim(),
                role: document.getElementById('team-user-role').value,
                password: document.getElementById('team-user-pass').value,
                max_concurrent_orders: Number(document.getElementById('team-user-max').value || 1),
                is_available: !!document.getElementById('team-user-avail').checked,
                is_active: !!document.getElementById('team-user-active').checked
            };
            const url = uid ? '/api/dashboard/users/update' : '/api/dashboard/users';
            if (uid) payload.id = Number(uid);

            const res = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (res.ok && data.success) {
                closeTeamUserModal();
                fetchTeamUsers();
                if (Array.isArray(data.auto_assigned) && data.auto_assigned.length > 0) {
                    alert(`✅ Account saved & auto-assigned ${data.auto_assigned.length} waiting order(s)!`);
                }
            } else {
                alert('❌ ' + (data.error || 'Could not save user account'));
            }
        }

        async function toggleUserAvailabilityAdmin(uid, currentAvail) {
            const res = await fetch('/api/dashboard/users/update', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: uid, is_available: !currentAvail })
            });
            const data = await res.json();
            if (res.ok && data.success) {
                fetchTeamUsers();
                if (Array.isArray(data.auto_assigned) && data.auto_assigned.length > 0) {
                    alert(`✨ Marked Free and auto-assigned ${data.auto_assigned.length} waiting order(s)!`);
                }
            }
        }

        async function deleteTeamUser(uid, name) {
            if (!confirm(`Delete team user "${name}"?`)) return;
            const res = await fetch(`/api/dashboard/users?id=${uid}`, { method: 'DELETE' });
            const data = await res.json();
            if (res.ok && data.success) {
                fetchTeamUsers();
            } else {
                alert('❌ ' + (data.error || 'Could not delete user'));
            }
        }

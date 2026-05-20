/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — assets/js/app.js                            ║
 * ║  JavaScript principal — Fetch API & interactions            ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ COMPLET — Partie 4.1 + 4.2
 */

'use strict';

// ══════════════════════════════════════════════════════════════════════════
// ÉTAT GLOBAL
// ══════════════════════════════════════════════════════════════════════════
const STATE = {
    currentTab:    'all',       // Onglet actif : 'all' | 'upcoming' | 'full'
    dashInterval:  null,        // Référence setInterval du dashboard
    debounceTimer: null,        // Référence setTimeout du debounce
    selectedEvent: null,        // Événement sélectionné pour inscription
    previousFullEvents: [],     // Track des événements complets pour notifications
};

const CATEGORY_COLORS = {
    tech:     { bg: '#DBEAFE', text: '#1D4ED8', primary: '#2563EB' },
    design:   { bg: '#EDE9FE', text: '#6D28D9', primary: '#7C3AED' },
    business: { bg: '#FEF3C7', text: '#B45309', primary: '#EA580C' },
    science:  { bg: '#DCFCE7', text: '#15803D', primary: '#16A34A' },
};


// ══════════════════════════════════════════════════════════════════════════
// 4.1 — CHARGEMENT DES ÉVÉNEMENTS
// ══════════════════════════════════════════════════════════════════════════

/**
 * Charge les événements depuis api/events.php et les affiche.
 */
async function loadEvents() {
    const keyword   = document.getElementById('search-input')?.value || '';
    const category  = document.getElementById('filter-category')?.value || '';
    const hasPlaces = document.getElementById('filter-places')?.value === '1';
    
    showSkeletons();
    
    try {
        const response = await fetch('api/events.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify({ 
                keyword, 
                category, 
                has_places: hasPlaces, 
                tab: STATE.currentTab 
            })
        });
        
        if (!response.ok) throw new Error('HTTP ' + response.status);
        
        const data = await response.json();
        
        if (data.success) {
            renderEventCards(data.data);
        } else {
            showGridError(data.error ?? 'Erreur inconnue.');
        }
        
    } catch (err) {
        console.error('[loadEvents]', err);
        showToast('Impossible de charger les événements.', 'error');
        showGridError('Erreur de connexion au serveur.');
    }
}


// ══════════════════════════════════════════════════════════════════════════
// 4.1 — INSCRIPTION EN TEMPS RÉEL
// ══════════════════════════════════════════════════════════════════════════

/**
 * Soumet l'inscription d'un participant à un événement.
 */
async function registerToEvent(eventId, name, email) {
    setButtonLoading('btn-register', true, 'Inscription en cours…');
    
    try {
        const response = await fetch('events/register.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify({ event_id: eventId, name, email })
        });
        
        const data = await response.json();
        
        if (data.success) {
            closeRegisterModal();
            showToast('Inscription réussie ! Votre ticket PDF vous sera envoyé par email.', 'success');
            
            // Mise à jour temps réel de la carte
            if (data.event) {
                updateEventCard(eventId, data.event);
            }
            
            // Notification d'alerte 80% si envoyée
            if (data.alert_sent) {
                showToast('Alerte 80% envoyée à l\'organisateur', 'info');
            }
            
        } else {
            showToast(data.error ?? 'Erreur lors de l\'inscription.', 'error');
        }
        
    } catch (err) {
        console.error('[registerToEvent]', err);
        showToast('Erreur réseau. Veuillez réessayer.', 'error');
    } finally {
        setButtonLoading('btn-register', false, "S'inscrire");
    }
}

/**
 * Met à jour une carte d'événement après inscription sans recharger la page
 */
function updateEventCard(eventId, eventData) {
    const card = document.querySelector(`.event-card[data-event-id="${eventId}"]`);
    if (!card) return;
    
    // Mettre à jour le compteur de places
    const placesSpan = document.getElementById(`places-${eventId}`);
    if (placesSpan) {
        placesSpan.textContent = `${eventData.registered_count} / ${eventData.capacity}`;
    }
    
    // Mettre à jour la barre de progression
    const bar = document.getElementById(`bar-${eventId}`);
    if (bar) {
        const pct = eventData.fill_percentage || 0;
        bar.style.width = `${pct}%`;
        
        // Changer couleur si quasi plein ou complet
        const isFull = eventData.available_places <= 0;
        const isWarn = pct >= 80 && !isFull;
        const colors = CATEGORY_COLORS[eventData.category] || { primary: '#64748B' };
        const barColor = isFull ? '#DC2626' : isWarn ? '#F59E0B' : colors.primary;
        bar.style.background = barColor;
        
        if (placesSpan) {
            placesSpan.style.color = barColor;
        }
    }
    
    // Désactiver le bouton si complet
    const btn = document.getElementById(`btn-${eventId}`);
    if (btn && eventData.available_places <= 0) {
        btn.disabled = true;
        btn.textContent = 'Complet';
        btn.style.background = '#94A3B8';
        btn.removeAttribute('onclick');
    }
    
    // Mettre à jour le texte des places restantes
    const placesText = card.querySelector(`.text-slate-400.mt-1`);
    if (placesText && eventData.available_places !== undefined) {
        if (eventData.available_places > 0) {
            placesText.textContent = `${eventData.available_places} place(s) restante(s)`;
        } else {
            placesText.remove();
        }
    }
}


// ══════════════════════════════════════════════════════════════════════════
// 4.1 — RECHERCHE AVEC DEBOUNCE
// ══════════════════════════════════════════════════════════════════════════

/**
 * Déclenche loadEvents() après un délai de 400ms sans frappe.
 */
function debounceSearch() {
    clearTimeout(STATE.debounceTimer);
    STATE.debounceTimer = setTimeout(loadEvents, 400);
}


// ══════════════════════════════════════════════════════════════════════════
// 4.2 — DASHBOARD TEMPS RÉEL
// ══════════════════════════════════════════════════════════════════════════

/**
 * Démarre le polling automatique du dashboard (toutes les 30s).
 */
function startDashboard() {
    if (STATE.dashInterval) clearInterval(STATE.dashInterval);
    fetchDashboardStats();
    STATE.dashInterval = setInterval(fetchDashboardStats, 30000);
}

/**
 * Récupère les statistiques depuis api/stats.php et met à jour le dashboard.
 */
async function fetchDashboardStats() {
    try {
        const response = await fetch('api/stats.php');
        if (!response.ok) throw new Error('HTTP ' + response.status);
        
        const data = await response.json();
        if (!data.success) throw new Error(data.error);
        
        // Sauvegarder les événements complets précédents pour notifications
        const previousFull = [...STATE.previousFullEvents];
        const currentFull = data.per_event?.filter(e => e.is_full).map(e => e.id) || [];
        STATE.previousFullEvents = currentFull;
        
        // Vérifier les nouveaux événements complets
        const newlyFull = currentFull.filter(id => !previousFull.includes(id));
        if (newlyFull.length > 0) {
            const fullEvents = data.per_event.filter(e => newlyFull.includes(e.id));
            fullEvents.forEach(event => {
                showToast(`⚠️ ${event.title} est COMPLET !`, 'warning');
            });
        }
        
        // Mise à jour KPI
        animateCounter('kpi-total', data.summary.total_registered);
        animateCounter('kpi-new-24h', data.summary.new_last_24h);
        animateCounter('kpi-alertes', data.summary.alert_count);
        document.getElementById('kpi-taux').textContent = data.summary.avg_fill_pct + '%';
        
        // Top 3
        renderTop3(data.top3);
        
        // Tableau des événements
        renderPerEventTable(data.per_event);
        
        // Graphique (si présent)
        if (data.registrations_by_day && data.registrations_by_day.length > 0) {
            renderRegistrationChart(data.registrations_by_day);
        }
        
        // Horodatage
        const lastUpdate = document.getElementById('last-update');
        if (lastUpdate) {
            lastUpdate.textContent = `Mis à jour à ${new Date().toLocaleTimeString('fr-FR')}`;
        }
        
        // Animation douce des cartes
        animateDashboardCards();
        
    } catch (err) {
        console.error('[fetchDashboardStats]', err);
        // Réessayer dans 10s
        clearInterval(STATE.dashInterval);
        setTimeout(() => {
            startDashboard();
        }, 10000);
        showToast('Erreur de chargement du dashboard. Nouvelle tentative dans 10s.', 'error');
    }
}

/**
 * Anime les cartes du dashboard (transition CSS)
 */
function animateDashboardCards() {
    const cards = document.querySelectorAll('.stat-card, .kpi-card');
    cards.forEach(card => {
        card.style.transform = 'scale(1.02)';
        setTimeout(() => {
            card.style.transform = 'scale(1)';
        }, 200);
    });
}

/**
 * Rend le tableau des événements dans le dashboard
 */
function renderPerEventTable(events) {
    const container = document.getElementById('events-table-body');
    if (!container) return;
    
    if (!events || events.length === 0) {
        container.innerHTML = '<tr><td colspan="5" class="text-center py-8 text-slate-400">Aucun événement</td></tr>';
        return;
    }
    
    container.innerHTML = events.map(e => `
        <tr class="border-b border-slate-100 hover:bg-slate-50 transition">
            <td class="py-3 px-4 font-medium text-slate-800">${escapeHtml(e.title)}</td>
            <td class="py-3 px-4 text-slate-600">${escapeHtml(e.category)}</td>
            <td class="py-3 px-4 text-center">${e.registered}/${e.capacity}</td>
            <td class="py-3 px-4">
                <div class="flex items-center gap-2">
                    <div class="flex-1 h-2 bg-slate-200 rounded-full overflow-hidden">
                        <div class="h-full rounded-full transition-all duration-300"
                             style="width: ${e.fill_pct}%; background: ${getCategoryColor(e.category)}">
                        </div>
                    </div>
                    <span class="text-xs font-bold ${e.fill_pct >= 80 ? 'text-amber-600' : 'text-slate-500'}">${e.fill_pct}%</span>
                </div>
            </td>
            <td class="py-3 px-4 text-center">
                ${e.is_full 
                    ? '<span class="badge-full">✓ Complet</span>' 
                    : `<span class="badge-available">${e.capacity - e.registered} places</span>`}
            </td>
        </tr>
    `).join('');
}

/**
 * Rend le Top 3 des événements
 */
function renderTop3(top3) {
    const container = document.getElementById('top3-container');
    if (!container) return;
    
    if (!top3 || top3.length === 0) {
        container.innerHTML = '<div class="text-center py-8 text-slate-400">Aucune donnée</div>';
        return;
    }
    
    container.innerHTML = top3.map((event, index) => {
        const medals = ['🥇', '🥈', '🥉'];
        return `
            <div class="flex items-center justify-between p-3 bg-slate-50 rounded-xl mb-2">
                <div class="flex items-center gap-3">
                    <span class="text-2xl">${medals[index] || '📌'}</span>
                    <div>
                        <p class="font-bold text-slate-800">${escapeHtml(event.title)}</p>
                        <p class="text-xs text-slate-400">${event.registered}/${event.capacity} inscrits</p>
                    </div>
                </div>
                <div class="text-right">
                    <span class="text-xl font-bold" style="color: ${getCategoryColor(event.category)}">${event.fill_pct}%</span>
                </div>
            </div>
        `;
    }).join('');
}

/**
 * Rend le graphique des inscriptions par jour (simplifié)
 */
function renderRegistrationChart(dailyData) {
    const container = document.getElementById('chart-container');
    if (!container) return;
    
    const maxCount = Math.max(...dailyData.map(d => d.count), 1);
    
    container.innerHTML = `
        <div class="flex items-end justify-around h-48 mt-4">
            ${dailyData.map(day => `
                <div class="flex flex-col items-center gap-2">
                    <div class="chart-bar transition-all duration-500"
                         style="height: ${(day.count / maxCount) * 120}px; background: #2563EB">
                    </div>
                    <span class="text-xs text-slate-500 rotate-45 origin-top-left">${day.day.substring(5)}</span>
                    <span class="text-xs font-bold text-slate-600">${day.count}</span>
                </div>
            `).join('')}
        </div>
    `;
}

/**
 * Retourne la couleur d'une catégorie
 */
function getCategoryColor(category) {
    const colors = {
        tech: '#2563EB',
        design: '#7C3AED',
        business: '#EA580C',
        science: '#16A34A'
    };
    return colors[category] || '#64748B';
}

/**
 * Échappe les caractères HTML pour éviter XSS
 */
function escapeHtml(str) {
    if (!str) return '';
    return str
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}


// ══════════════════════════════════════════════════════════════════════════
// MODALE D'INSCRIPTION
// ══════════════════════════════════════════════════════════════════════════

/**
 * Ouvre la modale d'inscription pour un événement
 */
function openRegisterModal(eventId) {
    STATE.selectedEvent = eventId;
    const modal = document.getElementById('register-modal');
    const eventTitle = document.querySelector(`.event-card[data-event-id="${eventId}"] h3`)?.textContent || 'cet événement';
    
    document.getElementById('modal-event-title').textContent = eventTitle;
    
    // Réinitialiser le formulaire
    document.getElementById('register-name').value = '';
    document.getElementById('register-email').value = '';
    
    modal.style.display = 'flex';
}

/**
 * Ferme la modale d'inscription
 */
function closeRegisterModal() {
    const modal = document.getElementById('register-modal');
    modal.style.display = 'none';
    STATE.selectedEvent = null;
}

/**
 * Soumet le formulaire d'inscription
 */
function submitRegistration() {
    const name = document.getElementById('register-name')?.value.trim();
    const email = document.getElementById('register-email')?.value.trim();
    
    if (!name || !email) {
        showToast('Veuillez remplir tous les champs', 'error');
        return;
    }
    
    if (!email.includes('@')) {
        showToast('Email invalide', 'error');
        return;
    }
    
    if (STATE.selectedEvent) {
        registerToEvent(STATE.selectedEvent, name, email);
    }
}


// ══════════════════════════════════════════════════════════════════════════
// INITIALISATION
// ══════════════════════════════════════════════════════════════════════════
document.addEventListener('DOMContentLoaded', () => {
    loadEvents();
    
    // Initialiser les filtres
    const searchInput = document.getElementById('search-input');
    const categoryFilter = document.getElementById('filter-category');
    const placesFilter = document.getElementById('filter-places');
    
    if (searchInput) searchInput.addEventListener('input', debounceSearch);
    if (categoryFilter) categoryFilter.addEventListener('change', loadEvents);
    if (placesFilter) placesFilter.addEventListener('change', loadEvents);
    
    // Si on est sur la page dashboard, démarrer le polling
    if (document.getElementById('dashboard-container')) {
        startDashboard();
    }
    
    // Fermer la modale au clic sur le X ou le fond
    const modal = document.getElementById('register-modal');
    if (modal) {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeRegisterModal();
        });
    }
});
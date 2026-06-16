/* ============================================
   HUNGER RELIEF — Volunteer Dashboard JS
   ============================================ */

(function () {
  'use strict';

  let myPickups = [];

  document.addEventListener('DOMContentLoaded', async function () {
    setupTabSwitching({
      'link-overview': 'tab-overview',
      'link-available': 'tab-available',
      'link-my-pickups': 'tab-my-pickups',
      'link-leaderboard': 'tab-leaderboard',
      'link-profile': 'tab-profile',
    });

    // Check auth
    const res = await apiCall('check');
    if (!res.success || !res.data) {
      window.location.href = 'login.html';
      return;
    }

    const user = res.data;
    document.body.dataset.userName = user.name;
    document.body.dataset.userEmail = user.email;
    document.body.dataset.userRole = user.role;
    populateSidebarUser();

    const title = document.getElementById('welcome-title');
    if (title) title.textContent = `Welcome back, ${user.name.split(' ')[0]}!`;

    loadStats();
    loadAvailableDonations();
    loadMyPickups();
    loadLeaderboard();
    loadProfile(user);

    // Pickup filter buttons
    document.querySelectorAll('#pickup-filters .filter-btn').forEach(btn => {
      btn.addEventListener('click', function () {
        document.querySelectorAll('#pickup-filters .filter-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        renderPickupsList(this.dataset.status);
      });
    });

    // Profile form
    const profileForm = document.getElementById('profile-form');
    if (profileForm) profileForm.addEventListener('submit', handleProfileUpdate);
  });

  async function loadStats() {
    const res = await apiCall('stats');
    if (res.success && res.data) {
      const d = res.data;
      animateCounter(document.getElementById('stat-deliveries'), d.delivered || 0);
      animateCounter(document.getElementById('stat-active'), (d.accepted || 0) + (d.picked_up || 0));

      const ratingEl = document.getElementById('stat-rating');
      if (ratingEl) ratingEl.textContent = '⭐ 4.8';

      const badgesCount = Math.floor((d.delivered || 0) / 10);
      animateCounter(document.getElementById('stat-badges'), badgesCount);
    }
  }

  async function loadAvailableDonations() {
    const res = await apiCall('donations', null, 'GET');
    const container = document.getElementById('available-donations-list');
    if (!container) return;

    if (!res.success || !res.data || res.data.length === 0) {
      container.innerHTML = `
        <div class="empty-state">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="width:64px;height:64px;">
            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
          </svg>
          <h3>No available donations</h3>
          <p>Check back later for new donation requests from donors.</p>
        </div>`;
      return;
    }

    // Filter pending donations (available for acceptance)
    const available = res.data.filter(d => d.status === 'pending');

    if (available.length === 0) {
      container.innerHTML = `
        <div class="empty-state">
          <h3>All caught up!</h3>
          <p>No pending donations to accept right now.</p>
        </div>`;
      return;
    }

    container.innerHTML = `<div class="grid" style="grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));">${available.map(d => `
      <div class="donation-card">
        <div class="donation-header">
          <span class="donation-title">${d.food_type || 'Food Donation'}</span>
          ${getStatusBadge(d.status)}
        </div>
        <div class="donation-body">
          <div class="donation-detail">
            <span class="donation-detail-label">Quantity</span>
            <span class="donation-detail-value">${d.quantity || '—'}</span>
          </div>
          <div class="donation-detail">
            <span class="donation-detail-label">Donor</span>
            <span class="donation-detail-value">${d.donor_name || '—'}</span>
          </div>
          <div class="donation-detail">
            <span class="donation-detail-label">Pickup Address</span>
            <span class="donation-detail-value">${d.pickup_address || '—'}</span>
          </div>
          <div class="donation-detail">
            <span class="donation-detail-label">Pickup Date</span>
            <span class="donation-detail-value">${formatDate(d.pickup_date)}</span>
          </div>
        </div>
        <div class="donation-footer">
          <span class="text-sm text-muted">Posted ${timeAgo(d.created_at)}</span>
          <button class="btn btn-primary btn-sm" onclick="acceptDonation(${d.id})">Accept Donation</button>
        </div>
      </div>
    `).join('')}</div>`;
  }

  async function loadMyPickups() {
    const res = await apiCall('donations');
    if (res.success && res.data) {
      myPickups = res.data.filter(d => d.status !== 'pending');
      renderPickupsList('active');
      renderActivePickups(myPickups.filter(d => d.status === 'accepted' || d.status === 'picked_up'));
    }
  }

  function renderActivePickups(active) {
    const container = document.getElementById('active-pickups-list');
    if (!container) return;

    if (active.length === 0) {
      container.innerHTML = `
        <div class="empty-state">
          <h3>No active pickups</h3>
          <p>Accept available donations to start delivering food to those in need.</p>
        </div>`;
      return;
    }

    container.innerHTML = active.map(d => `
      <div class="donation-card">
        <div class="donation-header">
          <span class="donation-title">${d.food_type}</span>
          ${getStatusBadge(d.status)}
        </div>
        <div class="donation-body">
          <div class="donation-detail">
            <span class="donation-detail-label">Donor</span>
            <span class="donation-detail-value">${d.donor_name || '—'}</span>
          </div>
          <div class="donation-detail">
            <span class="donation-detail-label">Pickup Address</span>
            <span class="donation-detail-value">${d.pickup_address || '—'}</span>
          </div>
          <div class="donation-detail">
            <span class="donation-detail-label">Quantity</span>
            <span class="donation-detail-value">${d.quantity}</span>
          </div>
        </div>
        ${renderStatusProgression(d.status)}
        <div class="donation-footer">
          <span class="text-sm text-muted">${formatDate(d.pickup_date)}</span>
          ${getActionButton(d)}
        </div>
      </div>
    `).join('');
  }

  function renderPickupsList(filter) {
    const container = document.getElementById('my-pickups-list');
    if (!container) return;

    let filtered;
    if (filter === 'active') {
      filtered = myPickups.filter(d => d.status === 'accepted' || d.status === 'picked_up');
    } else if (filter === 'completed') {
      filtered = myPickups.filter(d => d.status === 'delivered');
    } else {
      filtered = myPickups;
    }

    if (filtered.length === 0) {
      container.innerHTML = `
        <div class="empty-state">
          <h3>No ${filter} pickups</h3>
          <p>${filter === 'active' ? 'Accept some donations to get started!' : 'Complete deliveries to see them here.'}</p>
        </div>`;
      return;
    }

    container.innerHTML = filtered.map(d => `
      <div class="donation-card">
        <div class="donation-header">
          <span class="donation-title">${d.food_type}</span>
          ${getStatusBadge(d.status)}
        </div>
        <div class="donation-body">
          <div class="donation-detail"><span class="donation-detail-label">Donor</span><span class="donation-detail-value">${d.donor_name || '—'}</span></div>
          <div class="donation-detail"><span class="donation-detail-label">Quantity</span><span class="donation-detail-value">${d.quantity}</span></div>
          <div class="donation-detail"><span class="donation-detail-label">Pickup Address</span><span class="donation-detail-value">${d.pickup_address || '—'}</span></div>
          <div class="donation-detail"><span class="donation-detail-label">Pickup Date</span><span class="donation-detail-value">${formatDate(d.pickup_date)}</span></div>
        </div>
        ${renderStatusProgression(d.status)}
        <div class="donation-footer">
          <span class="text-sm text-muted">Accepted ${formatDate(d.updated_at)}</span>
          ${getActionButton(d)}
        </div>
      </div>
    `).join('');
  }

  function renderStatusProgression(status) {
    const steps = ['pending', 'accepted', 'picked_up', 'delivered'];
    const currentIdx = steps.indexOf(status);

    return `<div class="status-progression">
      ${steps.map((s, i) => {
        const labels = { pending: 'Pending', accepted: 'Accepted', picked_up: 'Picked Up', delivered: 'Delivered' };
        const isCompleted = i < currentIdx;
        const isCurrent = i === currentIdx;
        const cls = isCompleted ? 'completed' : (isCurrent ? 'current' : '');
        return `
          ${i > 0 ? `<div class="status-connector ${isCompleted ? 'completed' : ''}"></div>` : ''}
          <div class="status-step ${cls}">
            <div class="status-step-dot">${isCompleted ? '✓' : i + 1}</div>
            <span class="status-step-label">${labels[s]}</span>
          </div>`;
      }).join('')}
    </div>`;
  }

  function getActionButton(d) {
    if (d.status === 'accepted') {
      return `<button class="btn btn-primary btn-sm" onclick="updateStatus(${d.id}, 'picked_up')">Mark as Picked Up</button>`;
    } else if (d.status === 'picked_up') {
      return `<button class="btn btn-primary btn-sm" onclick="updateStatus(${d.id}, 'delivered')">Mark as Delivered</button>`;
    }
    return '';
  }

  // Global functions
  window.acceptDonation = async function (id) {
    const res = await apiCall('accept_donation', { donation_id: id });
    if (res.success) {
      showToast('Donation accepted! Go pick it up.', 'success');
      loadAvailableDonations();
      loadMyPickups();
      loadStats();
    } else {
      showToast(res.message || 'Failed to accept.', 'error');
    }
  };

  window.updateStatus = async function (id, newStatus) {
    const labels = { picked_up: 'picked up', delivered: 'delivered' };
    if (!confirm(`Mark this donation as ${labels[newStatus]}?`)) return;

    const res = await apiCall('update_status', { donation_id: id, status: newStatus });
    if (res.success) {
      showToast(`Donation marked as ${labels[newStatus]}!`, 'success');
      loadMyPickups();
      loadStats();
      if (newStatus === 'delivered') loadLeaderboard();
    } else {
      showToast(res.message || 'Failed to update.', 'error');
    }
  };

  async function loadLeaderboard() {
    const res = await apiCall('users', null, 'GET');
    const container = document.getElementById('leaderboard-list');
    if (!container) return;

    if (!res.success || !res.data) {
      container.innerHTML = '<div class="empty-state"><h3>Leaderboard unavailable</h3></div>';
      return;
    }

    const volunteers = (res.data || [])
      .filter(u => u.role === 'volunteer')
      .sort((a, b) => (b.total_deliveries || 0) - (a.total_deliveries || 0))
      .slice(0, 10);

    if (volunteers.length === 0) {
      container.innerHTML = '<div class="empty-state"><h3>No volunteers yet</h3></div>';
      return;
    }

    container.innerHTML = volunteers.map((v, i) => `
      <div class="leaderboard-item">
        <div class="leaderboard-rank">${i + 1}</div>
        <div class="avatar avatar-sm" style="background:${stringToColor(v.name)}">${getInitials(v.name)}</div>
        <div class="leaderboard-info">
          <div class="leaderboard-name">${v.name}</div>
          <div class="leaderboard-detail">${v.total_deliveries >= 50 ? '🏆 Certified' : `${50 - (v.total_deliveries || 0)} more to certificate`}</div>
        </div>
        <div class="leaderboard-score">${v.total_deliveries || 0}</div>
      </div>
    `).join('');
  }

  function loadProfile(user) {
    const avatar = document.getElementById('profile-avatar');
    const displayName = document.getElementById('profile-display-name');
    const displayEmail = document.getElementById('profile-display-email');
    if (avatar) avatar.textContent = getInitials(user.name);
    if (displayName) displayName.textContent = user.name;
    if (displayEmail) displayEmail.textContent = user.email;

    const n = document.getElementById('profile-name');
    const e = document.getElementById('profile-email');
    const p = document.getElementById('profile-phone');
    const a = document.getElementById('profile-address');
    if (n) n.value = user.name || '';
    if (e) e.value = user.email || '';
    if (p) p.value = user.phone || '';
    if (a) a.value = user.address || '';
  }

  async function handleProfileUpdate(e) {
    e.preventDefault();
    const btn = document.getElementById('save-profile-btn');
    btn.classList.add('btn-loading');
    btn.disabled = true;

    const data = {
      name: document.getElementById('profile-name').value,
      phone: document.getElementById('profile-phone').value,
      address: document.getElementById('profile-address').value,
    };

    const res = await apiCall('update_profile', data);
    btn.classList.remove('btn-loading');
    btn.disabled = false;

    if (res.success) {
      showToast('Profile updated!', 'success');
      document.body.dataset.userName = data.name;
      populateSidebarUser();
      document.getElementById('profile-display-name').textContent = data.name;
      document.getElementById('profile-avatar').textContent = getInitials(data.name);
    } else {
      showToast(res.message || 'Failed to update.', 'error');
    }
  }
})();

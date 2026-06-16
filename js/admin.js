/* ============================================
   HUNGER RELIEF — Admin Dashboard JS
   ============================================ */

(function () {
  'use strict';

  let allUsers = [];
  let allDonations = [];

  document.addEventListener('DOMContentLoaded', async function () {
    setupTabSwitching({
      'link-overview': 'tab-overview',
      'link-users': 'tab-users',
      'link-donations': 'tab-donations',
      'link-activity': 'tab-activity',
      'link-reports': 'tab-reports',
    });

    // Check auth
    const res = await apiCall('check');
    if (!res.success || !res.data || res.data.role !== 'admin') {
      window.location.href = 'login.html';
      return;
    }

    const user = res.data;
    document.body.dataset.userName = user.name;
    document.body.dataset.userEmail = user.email;
    document.body.dataset.userRole = user.role;
    populateSidebarUser();

    // Load all data
    loadStats();
    loadUsers();
    loadDonations();
    loadActivityLog();
    loadActivityFeed();

    // User filter buttons
    document.querySelectorAll('#user-filters .filter-btn').forEach(btn => {
      btn.addEventListener('click', function () {
        document.querySelectorAll('#user-filters .filter-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        renderUsersTable(this.dataset.role);
      });
    });

    // Donation filter buttons
    document.querySelectorAll('#admin-donation-filters .filter-btn').forEach(btn => {
      btn.addEventListener('click', function () {
        document.querySelectorAll('#admin-donation-filters .filter-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        renderDonationsTable(this.dataset.status);
      });
    });
  });

  async function loadStats() {
    const res = await apiCall('stats');
    if (res.success && res.data) {
      const d = res.data;
      animateCounter(document.getElementById('stat-users'), d.total_users || 0);
      animateCounter(document.getElementById('stat-donations'), d.total_donations || 0);
      animateCounter(document.getElementById('stat-volunteers'), d.total_volunteers || 0);
      animateCounter(document.getElementById('stat-food'), d.delivered || 0);

      // Render status chart
      renderStatusChart(d);
    }
  }

  function renderStatusChart(data) {
    const container = document.getElementById('status-chart');
    if (!container) return;

    const statuses = [
      { key: 'pending', label: 'Pending', color: 'var(--status-pending)', count: data.pending || 0 },
      { key: 'accepted', label: 'Accepted', color: 'var(--status-accepted)', count: data.accepted || 0 },
      { key: 'picked_up', label: 'Picked Up', color: 'var(--status-picked-up)', count: data.picked_up || 0 },
      { key: 'delivered', label: 'Delivered', color: 'var(--status-delivered)', count: data.delivered || 0 },
      { key: 'cancelled', label: 'Cancelled', color: 'var(--status-cancelled)', count: data.cancelled || 0 },
    ];

    const total = statuses.reduce((sum, s) => sum + s.count, 0) || 1;

    container.innerHTML = `
      <div class="h-bar-chart">
        ${statuses.map(s => `
          <div class="h-bar">
            <span class="h-bar-label">${s.label}</span>
            <div class="h-bar-track">
              <div class="h-bar-fill" style="width: ${(s.count / total * 100)}%; background: ${s.color};">${s.count}</div>
            </div>
          </div>
        `).join('')}
      </div>
      <p class="text-sm text-muted" style="margin-top:var(--space-4);text-align:center;">Total: ${total} donations</p>
    `;
  }

  async function loadUsers() {
    const res = await apiCall('users', null, 'GET');
    if (res.success && res.data) {
      allUsers = res.data;
      renderUsersTable('all');
      renderReports();
    } else {
      document.getElementById('users-table-body').innerHTML =
        '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);">No users found.</td></tr>';
    }
  }

  function renderUsersTable(roleFilter) {
    const tbody = document.getElementById('users-table-body');
    if (!tbody) return;

    const filtered = roleFilter === 'all' ? allUsers : allUsers.filter(u => u.role === roleFilter);

    if (filtered.length === 0) {
      tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:var(--space-6);">No users match this filter.</td></tr>';
      return;
    }

    tbody.innerHTML = filtered.map(u => `
      <tr>
        <td>
          <div style="display:flex;align-items:center;gap:var(--space-3);">
            <div class="avatar avatar-sm" style="background:${stringToColor(u.name)}">${getInitials(u.name)}</div>
            <strong>${u.name || '—'}</strong>
          </div>
        </td>
        <td>${u.email || '—'}</td>
        <td>${getRoleBadge(u.role)}</td>
        <td>${u.is_active ? '<span class="badge badge-active">Active</span>' : '<span class="badge badge-inactive">Inactive</span>'}</td>
        <td>${u.total_donations || 0}</td>
        <td>${formatDate(u.created_at)}</td>
        <td>
          <button class="btn btn-sm ${u.is_active ? 'btn-danger' : 'btn-outline'}" onclick="toggleUser(${u.id}, ${u.is_active ? 0 : 1})">
            ${u.is_active ? 'Deactivate' : 'Activate'}
          </button>
        </td>
      </tr>
    `).join('');
  }

  window.toggleUser = async function (userId, activate) {
    const action = activate ? 'activate' : 'deactivate';
    if (!confirm(`Are you sure you want to ${action} this user?`)) return;

    const res = await apiCall('toggle_user', { user_id: userId });
    if (res.success) {
      showToast(`User ${action}d successfully.`, 'success');
      loadUsers();
      loadStats();
    } else {
      showToast(res.message || 'Failed to update user.', 'error');
    }
  };

  async function loadDonations() {
    const res = await apiCall('donations');
    if (res.success && res.data) {
      allDonations = res.data;
      renderDonationsTable('all');
    } else {
      document.getElementById('donations-table-body').innerHTML =
        '<tr><td colspan="8" style="text-align:center;color:var(--text-muted);">No donations found.</td></tr>';
    }
  }

  function renderDonationsTable(statusFilter) {
    const tbody = document.getElementById('donations-table-body');
    if (!tbody) return;

    const filtered = statusFilter === 'all' ? allDonations : allDonations.filter(d => d.status === statusFilter);

    if (filtered.length === 0) {
      tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:var(--space-6);">No donations match this filter.</td></tr>';
      return;
    }

    tbody.innerHTML = filtered.map(d => `
      <tr>
        <td>#${d.id}</td>
        <td>${d.donor_name || '—'}</td>
        <td>${d.food_type || '—'}</td>
        <td>${d.quantity || '—'}</td>
        <td>${d.volunteer_name || '—'}</td>
        <td>${getStatusBadge(d.status)}</td>
        <td>${formatDate(d.created_at)}</td>
        <td>
          ${d.status === 'pending' ? `<button class="btn btn-danger btn-sm" onclick="adminCancelDonation(${d.id})">Cancel</button>` : '—'}
        </td>
      </tr>
    `).join('');
  }

  window.adminCancelDonation = async function (id) {
    if (!confirm('Cancel this donation?')) return;
    const res = await apiCall('cancel_donation', { donation_id: id });
    if (res.success) {
      showToast('Donation cancelled.', 'success');
      loadDonations();
      loadStats();
    } else {
      showToast(res.message || 'Failed to cancel.', 'error');
    }
  };

  async function loadActivityLog() {
    const res = await apiCall('activity', null, 'GET');
    const tbody = document.getElementById('activity-table-body');
    if (!tbody) return;

    if (!res.success || !res.data || res.data.length === 0) {
      tbody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:var(--space-6);">No activity recorded yet.</td></tr>';
      return;
    }

    tbody.innerHTML = res.data.map(a => `
      <tr>
        <td><strong>${a.user_name || '—'}</strong></td>
        <td>${a.action || '—'}</td>
        <td class="text-muted">${a.details || '—'}</td>
        <td>${timeAgo(a.created_at)}</td>
      </tr>
    `).join('');
  }

  async function loadActivityFeed() {
    const res = await apiCall('activity', null, 'GET');
    const container = document.getElementById('activity-feed');
    if (!container) return;

    if (!res.success || !res.data || res.data.length === 0) {
      container.innerHTML = '<div class="empty-state"><h3>No recent activity</h3></div>';
      return;
    }

    const recent = res.data.slice(0, 8);
    container.innerHTML = recent.map(a => `
      <div class="activity-item">
        <div class="activity-dot"></div>
        <div class="activity-content">
          <div class="activity-text"><strong>${a.user_name || 'User'}</strong> ${a.action || ''}</div>
          <div class="activity-time">${timeAgo(a.created_at)}</div>
        </div>
      </div>
    `).join('');
  }

  function renderReports() {
    // Donations by Type
    const typeChart = document.getElementById('type-chart');
    if (typeChart && allDonations.length > 0) {
      const typeCounts = {};
      allDonations.forEach(d => {
        typeCounts[d.food_type] = (typeCounts[d.food_type] || 0) + 1;
      });

      const maxCount = Math.max(...Object.values(typeCounts), 1);
      const colors = ['var(--primary)', 'var(--info)', 'var(--accent)', 'var(--status-picked-up)', 'var(--error)', 'var(--success)'];

      typeChart.innerHTML = Object.entries(typeCounts)
        .sort((a, b) => b[1] - a[1])
        .map(([type, count], i) => `
          <div class="h-bar">
            <span class="h-bar-label">${type}</span>
            <div class="h-bar-track">
              <div class="h-bar-fill" style="width: ${(count / maxCount * 100)}%; background: ${colors[i % colors.length]};">${count}</div>
            </div>
          </div>
        `).join('');
    }

    // Top Donors
    const donorsList = document.getElementById('top-donors-list');
    if (donorsList) {
      const donors = allUsers
        .filter(u => u.role === 'donor')
        .sort((a, b) => (b.total_donations || 0) - (a.total_donations || 0))
        .slice(0, 5);

      if (donors.length === 0) {
        donorsList.innerHTML = '<div class="empty-state"><h3>No donors yet</h3></div>';
      } else {
        donorsList.innerHTML = donors.map((d, i) => `
          <div class="leaderboard-item">
            <div class="leaderboard-rank">${i + 1}</div>
            <div class="avatar avatar-sm" style="background:${stringToColor(d.name)}">${getInitials(d.name)}</div>
            <div class="leaderboard-info">
              <div class="leaderboard-name">${d.name}</div>
              <div class="leaderboard-detail">${d.email}</div>
            </div>
            <div class="leaderboard-score">${d.total_donations || 0}</div>
          </div>
        `).join('');
      }
    }

    // Top Volunteers
    const volsList = document.getElementById('top-volunteers-list');
    if (volsList) {
      const vols = allUsers
        .filter(u => u.role === 'volunteer')
        .sort((a, b) => (b.total_deliveries || 0) - (a.total_deliveries || 0))
        .slice(0, 5);

      if (vols.length === 0) {
        volsList.innerHTML = '<div class="empty-state"><h3>No volunteers yet</h3></div>';
      } else {
        volsList.innerHTML = vols.map((v, i) => `
          <div class="leaderboard-item">
            <div class="leaderboard-rank">${i + 1}</div>
            <div class="avatar avatar-sm" style="background:${stringToColor(v.name)}">${getInitials(v.name)}</div>
            <div class="leaderboard-info">
              <div class="leaderboard-name">${v.name}</div>
              <div class="leaderboard-detail">${v.total_deliveries >= 50 ? '🏆 Certified' : `${v.total_deliveries || 0} deliveries`}</div>
            </div>
            <div class="leaderboard-score">${v.total_deliveries || 0}</div>
          </div>
        `).join('');
      }
    }
  }
})();

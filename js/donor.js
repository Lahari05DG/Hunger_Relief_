/* ============================================
   HUNGER RELIEF — Donor Dashboard JS
   ============================================ */

(function () {
  'use strict';

  let allDonations = [];

  document.addEventListener('DOMContentLoaded', async function () {
    // Tab switching
    setupTabSwitching({
      'link-overview': 'tab-overview',
      'link-new-donation': 'tab-new-donation',
      'link-my-donations': 'tab-my-donations',
      'link-profile': 'tab-profile',
    });

    // View all link
    const viewAll = document.getElementById('view-all-donations');
    if (viewAll) {
      viewAll.addEventListener('click', (e) => {
        e.preventDefault();
        document.getElementById('link-my-donations').click();
      });
    }

    // Check auth & load data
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

    // Load data
    loadStats();
    loadDonations();
    loadProfile(user);

    // Donation form
    const donationForm = document.getElementById('donation-form');
    if (donationForm) {
      // Set minimum date to today
      const today = new Date().toISOString().split('T')[0];
      const pickupDate = document.getElementById('pickup-date');
      if (pickupDate) pickupDate.min = today;

      donationForm.addEventListener('submit', handleDonationSubmit);
    }

    // Filter buttons
    document.querySelectorAll('#donation-filters .filter-btn').forEach(btn => {
      btn.addEventListener('click', function () {
        document.querySelectorAll('#donation-filters .filter-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        renderDonationsList(this.dataset.status);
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
      animateCounter(document.getElementById('stat-total'), d.total_donations || 0);
      animateCounter(document.getElementById('stat-pending'), d.pending || 0);
      animateCounter(document.getElementById('stat-delivered'), d.delivered || 0);
      animateCounter(document.getElementById('stat-impact'), (d.delivered || 0) * 10, 1200, '');
    }
  }

  async function loadDonations() {
    const res = await apiCall('donations');
    if (res.success && res.data) {
      allDonations = res.data;
      renderRecentTable(allDonations.slice(0, 5));
      renderDonationsList('all');
    } else {
      document.getElementById('recent-donations-body').innerHTML =
        '<tr><td colspan="5" style="text-align:center;color:var(--text-muted);padding:var(--space-6);">No donations yet. Start by submitting one!</td></tr>';
    }
  }

  function renderRecentTable(donations) {
    const tbody = document.getElementById('recent-donations-body');
    if (!tbody) return;

    if (donations.length === 0) {
      tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:var(--text-muted);padding:var(--space-6);">No donations yet.</td></tr>';
      return;
    }

    tbody.innerHTML = donations.map(d => `
      <tr>
        <td><strong>${d.food_type || '—'}</strong></td>
        <td>${d.quantity || '—'}</td>
        <td>${getStatusBadge(d.status)}</td>
        <td>${formatDate(d.created_at)}</td>
        <td>${d.status === 'pending' ? `<button class="btn btn-danger btn-sm" onclick="cancelDonation(${d.id})">Cancel</button>` : '—'}</td>
      </tr>
    `).join('');
  }

  function renderDonationsList(filter) {
    const container = document.getElementById('my-donations-list');
    if (!container) return;

    const filtered = filter === 'all' ? allDonations : allDonations.filter(d => d.status === filter);

    if (filtered.length === 0) {
      container.innerHTML = `
        <div class="empty-state">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="width:64px;height:64px;">
            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
          </svg>
          <h3>No ${filter === 'all' ? '' : filter.replace('_', ' ')} donations found</h3>
          <p>${filter === 'all' ? 'Submit your first donation to get started!' : 'No donations match this filter.'}</p>
        </div>`;
      return;
    }

    container.innerHTML = filtered.map(d => `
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
            <span class="donation-detail-label">Pickup Address</span>
            <span class="donation-detail-value">${d.pickup_address || '—'}</span>
          </div>
          <div class="donation-detail">
            <span class="donation-detail-label">Pickup Date</span>
            <span class="donation-detail-value">${formatDate(d.pickup_date)}</span>
          </div>
          <div class="donation-detail">
            <span class="donation-detail-label">Volunteer</span>
            <span class="donation-detail-value">${d.volunteer_name || 'Not yet assigned'}</span>
          </div>
        </div>
        <div class="donation-footer">
          <span class="text-sm text-muted">Submitted ${formatDate(d.created_at)}</span>
          ${d.status === 'pending' ? `<button class="btn btn-danger btn-sm" onclick="cancelDonation(${d.id})">Cancel</button>` : ''}
        </div>
      </div>
    `).join('');
  }

  async function handleDonationSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('submit-donation-btn');
    btn.classList.add('btn-loading');
    btn.disabled = true;

    const form = e.target;
    const data = {
      food_type: form.food_type.value,
      quantity: form.quantity.value,
      description: form.description.value,
      pickup_address: form.pickup_address.value,
      pickup_date: form.pickup_date.value,
      pickup_time: form.pickup_time.value,
      expiry_date: form.expiry_date.value,
    };

    if (!data.food_type || !data.quantity || !data.pickup_address || !data.pickup_date || !data.pickup_time) {
      showToast('Please fill in all required fields.', 'error');
      btn.classList.remove('btn-loading');
      btn.disabled = false;
      return;
    }

    const res = await apiCall('donate', data);

    btn.classList.remove('btn-loading');
    btn.disabled = false;

    if (res.success) {
      showToast('Donation submitted successfully!', 'success');
      form.reset();
      loadStats();
      loadDonations();
      // Switch to My Donations tab
      setTimeout(() => document.getElementById('link-my-donations').click(), 1000);
    } else {
      showToast(res.message || 'Failed to submit donation.', 'error');
    }
  }

  // Global cancel function
  window.cancelDonation = async function (id) {
    if (!confirm('Are you sure you want to cancel this donation?')) return;
    const res = await apiCall('cancel_donation', { donation_id: id });
    if (res.success) {
      showToast('Donation cancelled.', 'success');
      loadStats();
      loadDonations();
    } else {
      showToast(res.message || 'Failed to cancel.', 'error');
    }
  };

  function loadProfile(user) {
    const avatar = document.getElementById('profile-avatar');
    const displayName = document.getElementById('profile-display-name');
    const displayEmail = document.getElementById('profile-display-email');

    if (avatar) avatar.textContent = getInitials(user.name);
    if (displayName) displayName.textContent = user.name;
    if (displayEmail) displayEmail.textContent = user.email;

    const nameInput = document.getElementById('profile-name');
    const emailInput = document.getElementById('profile-email');
    const phoneInput = document.getElementById('profile-phone');
    const addressInput = document.getElementById('profile-address');

    if (nameInput) nameInput.value = user.name || '';
    if (emailInput) emailInput.value = user.email || '';
    if (phoneInput) phoneInput.value = user.phone || '';
    if (addressInput) addressInput.value = user.address || '';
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
      showToast('Profile updated successfully!', 'success');
      document.body.dataset.userName = data.name;
      populateSidebarUser();
      document.getElementById('profile-display-name').textContent = data.name;
      document.getElementById('profile-avatar').textContent = getInitials(data.name);
      document.getElementById('welcome-title').textContent = `Welcome back, ${data.name.split(' ')[0]}!`;
    } else {
      showToast(res.message || 'Failed to update profile.', 'error');
    }
  }
})();

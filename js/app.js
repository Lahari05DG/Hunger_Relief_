/* ============================================
   HUNGER RELIEF — Shared App Utilities
   Common functions used across all dashboards
   ============================================ */

const API_BASE = 'php/api.php';

/**
 * Make an API call with fetch
 * @param {string} action - The API action
 * @param {object} data - POST body data (optional)
 * @param {string} method - HTTP method (default: GET for no data, POST for data)
 * @returns {Promise<object>} - JSON response
 */
async function apiCall(action, data = null, method = null) {
  const url = `${API_BASE}?action=${encodeURIComponent(action)}`;
  const options = {
    headers: { 'Content-Type': 'application/json' },
  };

  if (data) {
    options.method = method || 'POST';
    options.body = JSON.stringify(data);
  } else {
    options.method = method || 'GET';
  }

  try {
    const response = await fetch(url, options);
    const json = await response.json();
    return json;
  } catch (error) {
    console.error(`API Error [${action}]:`, error);
    return { success: false, message: 'Network error. Please try again.' };
  }
}

/**
 * Show a toast notification
 * @param {string} message - The toast message
 * @param {string} type - 'success', 'error', or 'warning'
 * @param {number} duration - Auto-dismiss duration in ms (default 4000)
 */
function showToast(message, type = 'success', duration = 4000) {
  const container = document.getElementById('toast-container');
  if (!container) return;

  const iconMap = {
    success: `<svg class="toast-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>`,
    error: `<svg class="toast-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>`,
    warning: `<svg class="toast-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>`,
  };

  const toast = document.createElement('div');
  toast.className = `toast toast-${type}`;
  toast.innerHTML = `
    ${iconMap[type] || iconMap.success}
    <span class="toast-message">${message}</span>
    <button class="toast-close" onclick="dismissToast(this)">&times;</button>
  `;

  container.appendChild(toast);

  // Auto dismiss
  const timer = setTimeout(() => {
    dismissToast(toast.querySelector('.toast-close'));
  }, duration);

  toast.dataset.timer = timer;
}

/**
 * Dismiss a toast notification
 * @param {HTMLElement} closeBtn - The close button or toast element
 */
function dismissToast(closeBtn) {
  const toast = closeBtn.closest('.toast');
  if (!toast || toast.classList.contains('removing')) return;

  clearTimeout(Number(toast.dataset.timer));
  toast.classList.add('removing');
  setTimeout(() => toast.remove(), 300);
}

/**
 * Get initials from a name
 * @param {string} name - Full name
 * @returns {string} - Initials (max 2 characters)
 */
function getInitials(name) {
  if (!name) return '?';
  return name
    .split(' ')
    .map(w => w[0])
    .filter(Boolean)
    .slice(0, 2)
    .join('')
    .toUpperCase();
}

/**
 * Format a date string nicely
 * @param {string} dateStr - ISO date string or date
 * @returns {string} - Formatted date
 */
function formatDate(dateStr) {
  if (!dateStr) return '—';
  const date = new Date(dateStr);
  if (isNaN(date.getTime())) return dateStr;
  return date.toLocaleDateString('en-US', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  });
}

/**
 * Format a date with time
 * @param {string} dateStr - ISO date string
 * @returns {string} - Formatted date and time
 */
function formatDateTime(dateStr) {
  if (!dateStr) return '—';
  const date = new Date(dateStr);
  if (isNaN(date.getTime())) return dateStr;
  return date.toLocaleDateString('en-US', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

/**
 * Get time ago string
 * @param {string} dateStr - ISO date string
 * @returns {string} - e.g. "2 hours ago"
 */
function timeAgo(dateStr) {
  if (!dateStr) return '';
  const date = new Date(dateStr);
  const now = new Date();
  const diffMs = now - date;
  const diffSec = Math.floor(diffMs / 1000);
  const diffMin = Math.floor(diffSec / 60);
  const diffHr = Math.floor(diffMin / 60);
  const diffDay = Math.floor(diffHr / 24);

  if (diffSec < 60) return 'just now';
  if (diffMin < 60) return `${diffMin}m ago`;
  if (diffHr < 24) return `${diffHr}h ago`;
  if (diffDay < 7) return `${diffDay}d ago`;
  return formatDate(dateStr);
}

/**
 * Get status badge HTML
 * @param {string} status - Status string
 * @returns {string} - Badge HTML
 */
function getStatusBadge(status) {
  const statusMap = {
    pending: 'badge-pending',
    accepted: 'badge-accepted',
    picked_up: 'badge-picked-up',
    'picked up': 'badge-picked-up',
    delivered: 'badge-delivered',
    cancelled: 'badge-cancelled',
    active: 'badge-active',
    inactive: 'badge-inactive',
  };

  const cls = statusMap[(status || '').toLowerCase()] || 'badge-pending';
  const label = (status || 'Unknown').replace(/_/g, ' ');
  return `<span class="badge ${cls}">${label}</span>`;
}

/**
 * Get role badge HTML
 * @param {string} role - User role
 * @returns {string} - Badge HTML
 */
function getRoleBadge(role) {
  const roleMap = {
    donor: 'badge-donor',
    volunteer: 'badge-volunteer',
    admin: 'badge-admin',
  };
  const cls = roleMap[(role || '').toLowerCase()] || 'badge-donor';
  return `<span class="badge ${cls}">${role || 'User'}</span>`;
}

/**
 * Animate a number counting up
 * @param {HTMLElement} el - The element to animate
 * @param {number} target - Target number
 * @param {number} duration - Animation duration in ms
 * @param {string} suffix - Optional suffix (e.g., '%', '+')
 */
function animateCounter(el, target, duration = 1200, suffix = '') {
  if (!el) return;
  const start = 0;
  const startTime = performance.now();

  function update(currentTime) {
    const elapsed = currentTime - startTime;
    const progress = Math.min(elapsed / duration, 1);
    const eased = 1 - Math.pow(1 - progress, 3); // ease-out cubic
    const current = Math.round(start + (target - start) * eased);
    el.textContent = current.toLocaleString() + suffix;
    if (progress < 1) {
      requestAnimationFrame(update);
    }
  }

  requestAnimationFrame(update);
}

/**
 * Create skeleton loading row for tables
 * @param {number} cols - Number of columns
 * @returns {string} - Table row HTML
 */
function skeletonRow(cols) {
  let cells = '';
  for (let i = 0; i < cols; i++) {
    const width = 40 + Math.random() * 60;
    cells += `<td><div class="skeleton" style="height: 16px; width: ${width}%;">&nbsp;</div></td>`;
  }
  return `<tr>${cells}</tr>`;
}

/**
 * Create skeleton loading rows
 * @param {number} rows - Number of rows
 * @param {number} cols - Number of columns
 * @returns {string} - Multiple skeleton table rows
 */
function skeletonRows(rows, cols) {
  let html = '';
  for (let i = 0; i < rows; i++) {
    html += skeletonRow(cols);
  }
  return html;
}

/**
 * Handle logout
 */
async function handleLogout() {
  try {
    await apiCall('logout');
  } catch (e) {
    // ignore
  }
  window.location.href = 'index.html';
}

/**
 * Setup sidebar toggle for mobile
 */
function setupSidebarToggle() {
  const toggle = document.getElementById('sidebar-toggle');
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('sidebar-overlay');

  if (toggle && sidebar) {
    toggle.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      if (overlay) overlay.classList.toggle('active');
    });
  }

  if (overlay && sidebar) {
    overlay.addEventListener('click', () => {
      sidebar.classList.remove('open');
      overlay.classList.remove('active');
    });
  }
}

/**
 * Setup tab switching via sidebar links
 * @param {object} tabMap - { linkId: tabId, ... }
 */
function setupTabSwitching(tabMap) {
  Object.entries(tabMap).forEach(([linkId, tabId]) => {
    const link = document.getElementById(linkId);
    if (!link) return;

    link.addEventListener('click', (e) => {
      e.preventDefault();

      // Deactivate all sidebar links and hide all tabs
      document.querySelectorAll('.sidebar-link').forEach(l => l.classList.remove('sidebar-active'));
      document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));

      // Activate this link and show this tab
      link.classList.add('sidebar-active');
      const tab = document.getElementById(tabId);
      if (tab) tab.classList.add('active');

      // Close mobile sidebar
      const sidebar = document.getElementById('sidebar');
      const overlay = document.getElementById('sidebar-overlay');
      if (sidebar) sidebar.classList.remove('open');
      if (overlay) overlay.classList.remove('active');
    });
  });
}

/**
 * Get the current user data from body data attributes
 * @returns {object} - User data
 */
function getCurrentUser() {
  const body = document.body;
  return {
    id: body.dataset.userId || '1',
    name: body.dataset.userName || 'User',
    email: body.dataset.userEmail || '',
    role: body.dataset.userRole || 'donor',
    phone: body.dataset.userPhone || '',
    address: body.dataset.userAddress || '',
  };
}

/**
 * Populate sidebar user info
 */
function populateSidebarUser() {
  const user = getCurrentUser();
  const nameEl = document.getElementById('sidebar-user-name');
  const roleEl = document.getElementById('sidebar-user-role');
  const avatarEl = document.getElementById('sidebar-avatar');

  if (nameEl) nameEl.textContent = user.name;
  if (roleEl) roleEl.textContent = user.role;
  if (avatarEl) avatarEl.textContent = getInitials(user.name);
}

/**
 * Debounce utility
 */
function debounce(fn, delay = 300) {
  let timer;
  return (...args) => {
    clearTimeout(timer);
    timer = setTimeout(() => fn(...args), delay);
  };
}

/**
 * Generate a pseudo-random color from a string
 */
function stringToColor(str) {
  let hash = 0;
  for (let i = 0; i < (str || '').length; i++) {
    hash = str.charCodeAt(i) + ((hash << 5) - hash);
  }
  const colors = [
    '#6C63FF', '#00D4AA', '#FF6B6B', '#FFB830', '#3498DB',
    '#9B59B6', '#E74C3C', '#1ABC9C', '#F39C12', '#2ECC71'
  ];
  return colors[Math.abs(hash) % colors.length];
}

// Initialize common functionality when DOM loads
document.addEventListener('DOMContentLoaded', () => {
  setupSidebarToggle();
  populateSidebarUser();

  // ── Mobile Menu Toggle (Landing Page) ──
  const menuBtn = document.getElementById('mobile-menu-btn');
  const mobileMenu = document.getElementById('mobile-menu');
  if (menuBtn && mobileMenu) {
    menuBtn.addEventListener('click', function () {
      this.classList.toggle('active');
      mobileMenu.classList.toggle('active');
    });
    mobileMenu.querySelectorAll('.nav-link').forEach(link => {
      link.addEventListener('click', () => {
        menuBtn.classList.remove('active');
        mobileMenu.classList.remove('active');
      });
    });
  }

  // ── Navbar Scroll Effect ──
  const navbar = document.getElementById('navbar');
  if (navbar) {
    window.addEventListener('scroll', () => {
      navbar.classList.toggle('scrolled', window.scrollY > 50);
    });
  }

  // ── Smooth Scroll for Anchor Links ──
  document.querySelectorAll('a[href^="#"]').forEach(anchor => {
    anchor.addEventListener('click', function (e) {
      const targetId = this.getAttribute('href');
      if (targetId === '#') return;
      const target = document.querySelector(targetId);
      if (target) {
        e.preventDefault();
        target.scrollIntoView({ behavior: 'smooth' });
      }
    });
  });

  // ── Scroll Reveal Animations ──
  const reveals = document.querySelectorAll('.reveal');
  if (reveals.length > 0) {
    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach(entry => {
          if (entry.isIntersecting) {
            entry.target.classList.add('active');
          }
        });
      },
      { threshold: 0.15, rootMargin: '0px 0px -50px 0px' }
    );
    reveals.forEach(el => observer.observe(el));
  }

  // ── Animated Counters (Landing Page) ──
  const counters = document.querySelectorAll('[data-count]');
  if (counters.length > 0) {
    const counterObserver = new IntersectionObserver(
      (entries) => {
        entries.forEach(entry => {
          if (entry.isIntersecting && !entry.target.dataset.counted) {
            entry.target.dataset.counted = 'true';
            const target = parseInt(entry.target.dataset.count);
            animateCounter(entry.target, target, 1500, target >= 100 ? '+' : '');
          }
        });
      },
      { threshold: 0.5 }
    );
    counters.forEach(el => counterObserver.observe(el));
  }

  // ── Testimonial Carousel ──
  const track = document.getElementById('testimonial-track');
  const dots = document.querySelectorAll('.carousel-dot');
  if (track && dots.length > 0) {
    let currentSlide = 0;
    const totalSlides = dots.length;

    function goToSlide(index) {
      currentSlide = index;
      track.style.transform = `translateX(-${index * 100}%)`;
      dots.forEach((dot, i) => dot.classList.toggle('active', i === index));
    }

    dots.forEach(dot => {
      dot.addEventListener('click', () => goToSlide(parseInt(dot.dataset.index)));
    });

    setInterval(() => goToSlide((currentSlide + 1) % totalSlides), 5000);
  }
});

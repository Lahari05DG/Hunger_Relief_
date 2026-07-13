/* ============================================
   HUNGER RELIEF — Auth.js
   Login and Registration form handlers
   ============================================ */

(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {

    // ── Fetch CSRF Token ──
    fetch('php/auth.php?action=csrf')
      .then(r => r.json())
      .then(data => {
        if (data.success && data.data) {
          const token = data.data.csrf_token || data.data.token || '';
          document.querySelectorAll('#csrf_token, [name="csrf_token"]').forEach(el => {
            el.value = token;
          });
        }
      })
      .catch(() => {});

    // ── Password Visibility Toggle ──
    document.querySelectorAll('.password-toggle').forEach(btn => {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        const input = this.parentElement.querySelector('input');
        if (!input) return;
        const isPassword = input.type === 'password';
        input.type = isPassword ? 'text' : 'password';
        this.innerHTML = isPassword
          ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>'
          : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
      });
    });

    // ── LOGIN FORM ──
    const loginForm = document.getElementById('login-form');
    if (loginForm) {
      loginForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const btn = document.getElementById('login-btn');
        const email = document.getElementById('login-email').value.trim();
        const password = document.getElementById('login-password').value;

        if (!email || !password) {
          showToast('Please fill in all fields.', 'error');
          return;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
          showToast('Please enter a valid email address.', 'error');
          return;
        }

        btn.classList.add('btn-loading');
        btn.disabled = true;

        try {
          const formData = new FormData(loginForm);
          const response = await fetch('php/auth.php?action=login', {
            method: 'POST',
            body: formData,
          });
          const result = await response.json();

          if (result.success) {
            showToast('Login successful! Redirecting...', 'success');
            const redirectMap = {
              donor: 'donor-dashboard.html',
              volunteer: 'volunteer-dashboard.html',
              admin: 'admin-dashboard.html',
            };
            const userRole = result.data?.role || document.getElementById('login-role').value;
            setTimeout(() => {
              window.location.href = redirectMap[userRole] || 'donor-dashboard.html';
            }, 800);
          } else {
            showToast(result.message || 'Login failed. Check your credentials.', 'error');
          }
        } catch (err) {
          showToast('Network error. Please try again.', 'error');
        } finally {
          btn.classList.remove('btn-loading');
          btn.disabled = false;
        }
      });
    }

    // ── REGISTER FORM ──
    const registerForm = document.getElementById('register-form');
    if (registerForm) {

      // Role card selection
      document.querySelectorAll('.role-card').forEach(card => {
        card.addEventListener('click', function () {
          document.querySelectorAll('.role-card').forEach(c => c.classList.remove('selected'));
          this.classList.add('selected');
          document.getElementById('register-role').value = this.dataset.role;
        });
      });

      // Password strength indicator
      const passwordInput = document.getElementById('register-password');
      const segments = document.querySelectorAll('.password-strength .segment');
      if (passwordInput && segments.length > 0) {
        passwordInput.addEventListener('input', function () {
          const val = this.value;
          let score = 0;
          if (val.length >= 8) score++;
          if (/[A-Z]/.test(val)) score++;
          if (/[0-9]/.test(val)) score++;
          if (/[^A-Za-z0-9]/.test(val)) score++;

          const levels = ['weak', 'weak', 'fair', 'good', 'strong'];
          segments.forEach((seg, i) => {
            seg.className = 'segment';
            if (i < score) seg.classList.add(levels[score]);
          });
        });
      }

      // Form submission
      registerForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const btn = document.getElementById('register-btn');
        const name = document.getElementById('register-name').value.trim();
        const email = document.getElementById('register-email').value.trim();
        const password = document.getElementById('register-password').value;
        const confirm = document.getElementById('register-confirm').value;
        const terms = document.getElementById('terms');

        if (!name || !email || !password || !confirm) {
          showToast('Please fill in all required fields.', 'error');
          return;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
          showToast('Please enter a valid email address.', 'error');
          return;
        }
        if (password.length < 8) {
          showToast('Password must be at least 8 characters.', 'error');
          return;
        }
        if (password !== confirm) {
          showToast('Passwords do not match.', 'error');
          return;
        }
        if (terms && !terms.checked) {
          showToast('Please agree to the Terms of Service.', 'error');
          return;
        }

        btn.classList.add('btn-loading');
        btn.disabled = true;

        try {
          const formData = new FormData(registerForm);
          const response = await fetch('php/auth.php?action=register', {
            method: 'POST',
            body: formData,
          });
          const result = await response.json();

          if (result.success) {
            showToast('Account created successfully! Redirecting to login...', 'success');
            setTimeout(() => { window.location.href = 'login.html'; }, 1500);
          } else {
            showToast(result.message || 'Registration failed.', 'error');
          }
        } catch (err) {
          showToast('Network error. Please try again.', 'error');
        } finally {
          btn.classList.remove('btn-loading');
          btn.disabled = false;
        }
      });
    }
  });
})();

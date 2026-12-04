/**
 * Interaksi UI Halaman Utama
 * Sistem Informasi Pelaporan Kerusakan Fasilitas Kampus FUAD UINSI Samarinda
 */

document.addEventListener('DOMContentLoaded', () => {
  const siteHeader = document.getElementById('siteHeader');
  const revealItems = document.querySelectorAll('.reveal-item');

  // Efek bayangan halus pada header saat halaman digulir
  const handleHeaderScroll = () => {
    if (!siteHeader) return;
    if (window.scrollY > 12) {
      siteHeader.classList.add('is-scrolled');
    } else {
      siteHeader.classList.remove('is-scrolled');
    }
  };

  handleHeaderScroll();
  window.addEventListener('scroll', handleHeaderScroll, { passive: true });

  // Animasi muncul bertahap (staggered reveal) untuk hero dan card portal
  revealItems.forEach((item, index) => {
    const delay = Math.min(index * 95, 420);
    window.setTimeout(() => {
      item.classList.add('is-visible');
    }, delay);
  });

  // Feedback klik halus pada tombol Masuk Portal
  const portalButtons = document.querySelectorAll('.portal-btn');
  portalButtons.forEach((btn) => {
    btn.addEventListener('keydown', (event) => {
      if (event.key === ' ' || event.key === 'Enter') {
        btn.classList.add('active');
      }
    });
  });

  // Toggle tampil/sembunyikan kata sandi pada halaman login dan registrasi
  const togglePasswordButtons = document.querySelectorAll('.js-toggle-password, #togglePasswordBtn');
  togglePasswordButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      const targetId = btn.getAttribute('data-target') || 'password';
      const input = document.getElementById(targetId);
      if (!input) return;

      const isHidden = input.getAttribute('type') === 'password';
      input.setAttribute('type', isHidden ? 'text' : 'password');
      const icon = btn.querySelector('i');
      if (icon) {
        icon.classList.toggle('bi-eye', !isHidden);
        icon.classList.toggle('bi-eye-slash', isHidden);
      }
    });
  });
});

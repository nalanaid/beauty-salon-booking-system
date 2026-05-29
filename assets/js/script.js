document.addEventListener('DOMContentLoaded', () => {
    // Basic form validation for registration matching design aesthetic
    const registerForm = document.getElementById('registerForm');
    if (registerForm) {
        registerForm.addEventListener('submit', (e) => {
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;
            
            if (password !== confirm) {
                e.preventDefault();
                showAlert('Passwords do not match. Please ensure both fields are exactly the same.', 'Password Mismatch', 'error');
            }
        });
    }
});

// Smooth scroll to a section by ID
function smoothScrollTo(id) {
    const el = document.getElementById(id);
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

// FAQ Accordion toggle
function toggleFaq(btn) {
    const item = btn.closest('.faq-item');
    const isOpen = item.classList.contains('open');

    // Close all open items
    document.querySelectorAll('.faq-item.open').forEach(el => el.classList.remove('open'));

    // Toggle the clicked one
    if (!isOpen) {
        item.classList.add('open');
    }
}

// Contact form submit (frontend only)
function submitContactForm(e) {
    e.preventDefault();
    const success = document.getElementById('contact-success');
    if (success) {
        success.style.display = 'flex';
        e.target.reset();
    }
}

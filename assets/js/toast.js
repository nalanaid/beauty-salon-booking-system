/**
 * Lumiere Studio – shared toast notification utility
 * Usage: showToast('Your message', 'success' | 'error')
 */
(function () {
    function ensureContainer() {
        var c = document.getElementById('ls-toast-container');
        if (!c) {
            c = document.createElement('div');
            c.id = 'ls-toast-container';
            c.style.cssText = [
                'position:fixed',
                'bottom:28px',
                'right:28px',
                'z-index:99999',
                'display:flex',
                'flex-direction:column',
                'align-items:flex-end',
                'gap:12px',
                'pointer-events:none'
            ].join(';');
            document.body.appendChild(c);
        }
        return c;
    }

    function dismissToast(toast) {
        toast.classList.add('ls-toast-hide');
        toast.addEventListener('animationend', function () { toast.remove(); }, { once: true });
    }

    window.showToast = function (message, type) {
        type = type || 'success';
        var container = ensureContainer();

        var icon = type === 'success'
            ? '<i class="fa-solid fa-circle-check ls-toast-icon"></i>'
            : '<i class="fa-solid fa-circle-exclamation ls-toast-icon"></i>';

        var toast = document.createElement('div');
        toast.className = 'ls-toast ls-toast-' + type;
        toast.setAttribute('role', 'alert');
        toast.innerHTML = icon + '<span>' + message + '</span><button class="ls-toast-close" aria-label="Dismiss">&times;</button>';
        toast.style.pointerEvents = 'auto';

        container.appendChild(toast);

        toast.querySelector('.ls-toast-close').addEventListener('click', function () {
            dismissToast(toast);
        });

        setTimeout(function () { dismissToast(toast); }, 4500);
    };

    /* Inject styles once */
    if (!document.getElementById('ls-toast-style')) {
        var style = document.createElement('style');
        style.id = 'ls-toast-style';
        style.textContent = [
            '.ls-toast{display:flex;align-items:center;gap:12px;padding:14px 20px;border-radius:12px;font-size:14px;max-width:360px;box-shadow:0 8px 32px rgba(0,0,0,0.45);backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);opacity:0;transform:translateY(16px);animation:ls-toast-in 0.4s ease forwards;font-family:inherit;}',
            '.ls-toast-hide{animation:ls-toast-out 0.4s ease forwards!important;}',
            '@keyframes ls-toast-in{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}',
            '@keyframes ls-toast-out{from{opacity:1;transform:translateY(0)}to{opacity:0;transform:translateY(16px)}}',
            '.ls-toast-success{background:rgba(45,38,30,0.92);border:1px solid rgba(216,195,165,0.4);color:#efe0c8;}',
            '.ls-toast-success .ls-toast-icon{color:#d8c3a5;font-size:18px;}',
            '.ls-toast-error{background:rgba(45,30,28,0.92);border:1px solid rgba(198,140,120,0.4);color:#f0d4c8;}',
            '.ls-toast-error .ls-toast-icon{color:#e8a898;font-size:18px;}',
            '.ls-toast-close{margin-left:auto;background:none;border:none;color:inherit;opacity:0.5;cursor:pointer;padding:0 0 0 8px;font-size:16px;line-height:1;transition:opacity 0.2s;}',
            '.ls-toast-close:hover{opacity:1;}',
            '.ls-modal-overlay{position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.6);z-index:99998;display:flex;align-items:center;justify-content:center;opacity:0;animation:ls-modal-in 0.3s ease forwards;}',
            '.ls-modal-box{background:#f8f5f2;border-radius:16px;padding:28px 32px;max-width:420px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,0.4);text-align:center;transform:scale(0.9);animation:ls-modal-box-in 0.3s ease forwards;}',
            '@keyframes ls-modal-in{from{opacity:0}to{opacity:1}}',
            '@keyframes ls-modal-box-in{from{transform:scale(0.9);opacity:0}to{transform:scale(1);opacity:1}}',
            '.ls-modal-icon{font-size:48px;margin-bottom:16px;}',
            '.ls-modal-title{font-size:18px;font-weight:700;color:#3e3530;margin-bottom:12px;}',
            '.ls-modal-message{font-size:14px;color:#5a5048;margin-bottom:24px;line-height:1.5;}',
            '.ls-modal-buttons{display:flex;gap:12px;justify-content:center;}',
            '.ls-modal-btn{padding:10px 24px;border-radius:24px;border:none;font-size:14px;font-weight:600;cursor:pointer;transition:all 0.2s;font-family:inherit;}',
            '.ls-modal-btn-primary{background:#736b66;color:#fff;}',
            '.ls-modal-btn-primary:hover{background:#554e49;}',
            '.ls-modal-btn-secondary{background:transparent;color:#736b66;border:1px solid #736b66;}',
            '.ls-modal-btn-secondary:hover{background:rgba(115,107,102,0.1);}',
            '.ls-modal-btn-danger{background:#c6514c;color:#fff;}',
            '.ls-modal-btn-danger:hover{background:#a8433f;}'
        ].join('');
        document.head.appendChild(style);
    }

    function ensureModalOverlay() {
        var overlay = document.getElementById('ls-modal-overlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'ls-modal-overlay';
            overlay.className = 'ls-modal-overlay';
            overlay.style.display = 'none';
            document.body.appendChild(overlay);
        }
        return overlay;
    }

    window.showAlert = function(message, title, type) {
        type = type || 'info';
        title = title || (type === 'error' ? 'Error' : 'Notice');
        var overlay = ensureModalOverlay();
        
        var iconMap = {
            'success': '<i class="fa-solid fa-circle-check" style="color:#4da373;"></i>',
            'error': '<i class="fa-solid fa-circle-xmark" style="color:#c6514c;"></i>',
            'warning': '<i class="fa-solid fa-triangle-exclamation" style="color:#b07d00;"></i>',
            'info': '<i class="fa-solid fa-circle-info" style="color:#736b66;"></i>'
        };
        
        overlay.innerHTML = 
            '<div class="ls-modal-box">' +
                '<div class="ls-modal-icon">' + (iconMap[type] || iconMap.info) + '</div>' +
                '<div class="ls-modal-title">' + title + '</div>' +
                '<div class="ls-modal-message">' + message + '</div>' +
                '<div class="ls-modal-buttons">' +
                    '<button class="ls-modal-btn ls-modal-btn-primary" id="ls-alert-ok">OK</button>' +
                '</div>' +
            '</div>';
        
        overlay.style.display = 'flex';
        
        document.getElementById('ls-alert-ok').addEventListener('click', function() {
            overlay.style.display = 'none';
        });
        
        overlay.addEventListener('click', function(e) {
            if (e.target === overlay) {
                overlay.style.display = 'none';
            }
        });
    };

    window.showConfirm = function(message, title, onConfirm, onCancel) {
        title = title || 'Confirm';
        var overlay = ensureModalOverlay();
        
        overlay.innerHTML = 
            '<div class="ls-modal-box">' +
                '<div class="ls-modal-icon"><i class="fa-solid fa-circle-question" style="color:#736b66;"></i></div>' +
                '<div class="ls-modal-title">' + title + '</div>' +
                '<div class="ls-modal-message">' + message + '</div>' +
                '<div class="ls-modal-buttons">' +
                    '<button class="ls-modal-btn ls-modal-btn-secondary" id="ls-confirm-cancel">Cancel</button>' +
                    '<button class="ls-modal-btn ls-modal-btn-primary" id="ls-confirm-ok">Confirm</button>' +
                '</div>' +
            '</div>';
        
        overlay.style.display = 'flex';
        
        function close() {
            overlay.style.display = 'none';
        }
        
        document.getElementById('ls-confirm-ok').addEventListener('click', function() {
            close();
            if (onConfirm) onConfirm();
        });
        
        document.getElementById('ls-confirm-cancel').addEventListener('click', function() {
            close();
            if (onCancel) onCancel();
        });
        
        overlay.addEventListener('click', function(e) {
            if (e.target === overlay) {
                close();
                if (onCancel) onCancel();
            }
        });
    };

    window.showConfirmDelete = function(message, onConfirm, onCancel) {
        message = message || 'Are you sure you want to delete this item? This action cannot be undone.';
        var overlay = ensureModalOverlay();
        
        overlay.innerHTML = 
            '<div class="ls-modal-box">' +
                '<div class="ls-modal-icon"><i class="fa-solid fa-trash-can" style="color:#c6514c;"></i></div>' +
                '<div class="ls-modal-title" style="color:#c6514c;">Delete Confirmation</div>' +
                '<div class="ls-modal-message">' + message + '</div>' +
                '<div class="ls-modal-buttons">' +
                    '<button class="ls-modal-btn ls-modal-btn-secondary" id="ls-delete-cancel">Cancel</button>' +
                    '<button class="ls-modal-btn ls-modal-btn-danger" id="ls-delete-ok">Delete</button>' +
                '</div>' +
            '</div>';
        
        overlay.style.display = 'flex';
        
        function close() {
            overlay.style.display = 'none';
        }
        
        document.getElementById('ls-delete-ok').addEventListener('click', function() {
            close();
            if (onConfirm) onConfirm();
        });
        
        document.getElementById('ls-delete-cancel').addEventListener('click', function() {
            close();
            if (onCancel) onCancel();
        });
        
        overlay.addEventListener('click', function(e) {
            if (e.target === overlay) {
                close();
                if (onCancel) onCancel();
            }
        });
    };
})();

/**
 * SE Nexus (WCU Software Engineering Nexus) — Simple Beginner-Friendly Vanilla JavaScript
 *
 * Handles basic UI helpers without frameworks:
 * 1. Mobile navigation menu toggle
 * 2. Dismiss flash alert messages
 * 3. Show/hide password toggle
 * 4. Registration role -> Year Level toggle & password match check
 * 5. Client-side 5 MB / file extension check before upload
 * 6. Live search filter on cards
 * 7. Confirmation dialogs & demo login quick-fill buttons
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Mobile menu button
    var navToggle = document.querySelector('[data-nav-toggle]');
    var primaryNav = document.getElementById('primary-nav');
    if (navToggle && primaryNav) {
        navToggle.addEventListener('click', function () {
            primaryNav.classList.toggle('is-open');
        });
    }

    // 2. Close alert banner
    var closeButtons = document.querySelectorAll('[data-dismiss-alert]');
    closeButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var alertBox = btn.closest('.alert');
            if (alertBox) {
                alertBox.remove();
            }
        });
    });

    // 3. Password Show / Hide buttons
    var pwButtons = document.querySelectorAll('[data-toggle-password]');
    pwButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-toggle-password'));
            if (!input) {
                return;
            }
            if (input.type === 'password') {
                input.type = 'text';
                btn.textContent = 'Hide';
            } else {
                input.type = 'password';
                btn.textContent = 'Show';
            }
        });
    });

    // 4. Registration form: toggle Year Level & check passwords match
    var roleSelect = document.getElementById('reg-role');
    var yearGroup = document.getElementById('year-level-group');
    var yearSelect = document.getElementById('reg-year-level');
    if (roleSelect && yearGroup && yearSelect) {
        function updateYearField() {
            if (roleSelect.value === 'teacher') {
                yearGroup.classList.add('is-hidden');
                yearSelect.required = false;
                yearSelect.value = '';
            } else if (roleSelect.value === 'senior_mentor') {
                yearGroup.classList.remove('is-hidden');
                yearSelect.required = false;
            } else {
                yearGroup.classList.remove('is-hidden');
                yearSelect.required = true;
            }
        }
        roleSelect.addEventListener('change', updateYearField);
        updateYearField();
    }

    var regForm = document.getElementById('register-form');
    if (regForm) {
        regForm.addEventListener('submit', function (event) {
            var p1 = document.getElementById('reg-password');
            var p2 = document.getElementById('reg-password-confirm');
            var errBox = document.getElementById('reg-client-error');
            if (errBox) {
                errBox.classList.add('is-hidden');
            }
            if (p1 && p2 && p1.value !== p2.value) {
                event.preventDefault();
                if (errBox) {
                    errBox.textContent = 'Passwords do not match.';
                    errBox.classList.remove('is-hidden');
                }
            }
        });
    }

    // 5. Upload form: check file extension and 5 MB limit before submitting
    var uploadForm = document.querySelector('[data-upload-form]');
    if (uploadForm) {
        var fileInput = uploadForm.querySelector('input[type="file"]');
        var errorBox = uploadForm.querySelector('[data-upload-error]');
        var infoBox = uploadForm.querySelector('[data-upload-info]');
        var maxBytes = 5 * 1024 * 1024;
        var allowed = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'txt', 'zip', 'png', 'jpg'];

        function checkUploadFile() {
            if (errorBox) errorBox.classList.add('is-hidden');
            if (infoBox) infoBox.textContent = '';

            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                return false;
            }

            var file = fileInput.files[0];
            var ext = file.name.split('.').pop().toLowerCase();
            var sizeMB = (file.size / (1024 * 1024)).toFixed(2);

            if (infoBox) {
                infoBox.textContent = 'Selected: ' + file.name + ' (' + sizeMB + ' MB)';
            }

            if (allowed.indexOf(ext) === -1) {
                if (errorBox) {
                    errorBox.textContent = 'File type .' + ext + ' is not allowed.';
                    errorBox.classList.remove('is-hidden');
                }
                return false;
            }

            if (file.size > maxBytes) {
                if (errorBox) {
                    errorBox.textContent = 'File is too large (' + sizeMB + ' MB). Max size is 5 MB.';
                    errorBox.classList.remove('is-hidden');
                }
                return false;
            }

            return file.size > 0;
        }

        if (fileInput) {
            fileInput.addEventListener('change', checkUploadFile);
            uploadForm.addEventListener('submit', function (event) {
                if (!checkUploadFile()) {
                    event.preventDefault();
                }
            });
        }
    }

    // 6. Live search filter for cards
    var filterInputs = document.querySelectorAll('[data-live-filter]');
    filterInputs.forEach(function (input) {
        var container = document.querySelector(input.getAttribute('data-live-filter'));
        var emptyBox = document.querySelector(input.getAttribute('data-empty-notice'));
        if (!container) {
            return;
        }

        input.addEventListener('input', function () {
            var keyword = input.value.trim().toLowerCase();
            var items = container.querySelectorAll('[data-filter-item]');
            var visible = 0;

            items.forEach(function (item) {
                var text = (item.getAttribute('data-filter-text') || item.textContent).toLowerCase();
                var match = keyword === '' || text.indexOf(keyword) !== -1;
                item.classList.toggle('is-hidden', !match);
                if (match) {
                    visible++;
                }
            });

            if (emptyBox) {
                emptyBox.classList.toggle('is-hidden', visible > 0 || items.length === 0);
            }
        });
    });

    // 7. Confirmation prompts on delete / reject buttons
    var confirmItems = document.querySelectorAll('[data-confirm]');
    confirmItems.forEach(function (el) {
        var msg = el.getAttribute('data-confirm') || 'Are you sure?';
        el.addEventListener(el.tagName === 'FORM' ? 'submit' : 'click', function (event) {
            if (!window.confirm(msg)) {
                event.preventDefault();
            }
        });
    });

    // 8. Demo login Fill buttons
    var idInput = document.getElementById('login_identifier');
    var pwInput = document.getElementById('login_password');
    if (idInput && pwInput) {
        document.querySelectorAll('[data-demo-email]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                idInput.value = btn.getAttribute('data-demo-email');
                pwInput.value = btn.getAttribute('data-demo-pass');
            });
        });
    }
});

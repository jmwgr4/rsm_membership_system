/*Session timeout: 14 minutes warning, 15 minutes logout*/
let timeoutWarning = 840000; // 14 minutes
let timeoutLogout = 900000;  // 15 minutes

let warningTimer, logoutTimer;
let sessionWarningModal = null;
let countdownInterval = null;
let isWarningShown = false;

function resetTimers(){
    // Don't reset if warning is already shown
    if (isWarningShown) return;
    
    clearTimeout(warningTimer);
    clearTimeout(logoutTimer);
    if (countdownInterval) {
        clearInterval(countdownInterval);
    }

    warningTimer = setTimeout(function (){
        showSessionWarning();
    }, timeoutWarning);

    logoutTimer = setTimeout(function (){
        window.location.href = "logout.php";
    }, timeoutLogout);
}

function showSessionWarning() {
    isWarningShown = true;
    
    // Create modal if it doesn't exist
    if (!sessionWarningModal) {
        createSessionWarningModal();
    }
    
    // Show the modal
    const modal = new bootstrap.Modal(document.getElementById('sessionWarningModal'));
    modal.show();
    
    // Start countdown
    startCountdown();
}

function createSessionWarningModal() {
    // Create modal HTML with themed feedback modal
    const modalHTML = `
        <div class="modal fade feedback-modal feedback-warning" id="sessionWarningModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="fas fa-exclamation-triangle me-2"></i>Session Timeout Warning
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" style="display: none;"></button>
                    </div>
                    <div class="modal-body text-center">
                        <div class="mb-3">
                            <i class="fas fa-clock feedback-icon"></i>
                        </div>
                        <h5 class="mb-3">Your session will expire in:</h5>
                        <div class="countdown-timer countdown-warning" id="countdown-timer">60</div>
                        <p class="mb-0">Click "Stay Logged In" to continue, or you will be automatically logged out.</p>
                    </div>
                    <div class="modal-footer justify-content-center">
                        <button type="button" class="btn btn-success" id="extend-session-btn">
                            <i class="fas fa-clock me-2"></i>Stay Logged In
                        </button>
                        <button type="button" class="btn btn-secondary" id="logout-now-btn">
                            <i class="fas fa-sign-out-alt me-2"></i>Logout Now
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Add modal to body
    document.body.insertAdjacentHTML('beforeend', modalHTML);
    sessionWarningModal = document.getElementById('sessionWarningModal');
    
    // Add event listeners
    document.getElementById('extend-session-btn').addEventListener('click', extendSession);
    document.getElementById('logout-now-btn').addEventListener('click', logoutNow);
}

function startCountdown() {
    let timeLeft = 60; // 60 seconds
    const countdownElement = document.getElementById('countdown-timer');
    
    countdownInterval = setInterval(() => {
        timeLeft--;
        countdownElement.textContent = timeLeft;
        
        if (timeLeft <= 0) {
            clearInterval(countdownInterval);
            window.location.href = "logout.php";
        }
    }, 1000);
}

function extendSession() {
    // Make AJAX call to refresh session
    fetch('refresh_session.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Hide modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('sessionWarningModal'));
            modal.hide();
            
            // Clear countdown
            if (countdownInterval) {
                clearInterval(countdownInterval);
            }
            
            // Reset state and timers
            isWarningShown = false;
            resetTimers();
            
            // Show success message
            showNotification('Session extended successfully!', 'success');
        } else {
            window.location.href = "logout.php";
        }
    })
    .catch(() => {
        window.location.href = "logout.php";
    });
}

function logoutNow() {
    window.location.href = "logout.php";
}

function showNotification(message, type = 'info') {
    // Use feedback modal for better UX
    showFeedbackModal(message, type, false);
}

// Universal feedback modal function
function showFeedbackModal(message, type = 'info', showCloseButton = true, title = null) {
    const modalTypes = {
        'warning': { icon: 'fa-exclamation-triangle', defaultTitle: 'Warning' },
        'danger': { icon: 'fa-exclamation-circle', defaultTitle: 'Error' },
        'success': { icon: 'fa-check-circle', defaultTitle: 'Success' },
        'info': { icon: 'fa-info-circle', defaultTitle: 'Information' }
    };
    
    const config = modalTypes[type] || modalTypes['info'];
    const modalTitle = title || config.defaultTitle;
    
    // Remove existing feedback modal if any
    const existingModal = document.getElementById('feedbackModal');
    if (existingModal) {
        existingModal.remove();
    }
    
    const modalHTML = `
        <div class="modal fade feedback-modal feedback-${type}" id="feedbackModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="${showCloseButton}">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="fas ${config.icon} me-2"></i>${modalTitle}
                        </h5>
                        ${showCloseButton ? '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>' : ''}
                    </div>
                    <div class="modal-body text-center">
                        <div class="mb-3">
                            <i class="fas ${config.icon} feedback-icon"></i>
                        </div>
                        <p class="mb-0">${message}</p>
                    </div>
                    <div class="modal-footer justify-content-center">
                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    document.body.insertAdjacentHTML('beforeend', modalHTML);
    const modal = new bootstrap.Modal(document.getElementById('feedbackModal'));
    modal.show();
    
    // Auto-close after 5 seconds if close button is enabled
    if (showCloseButton) {
        setTimeout(() => {
            const modalElement = document.getElementById('feedbackModal');
            if (modalElement) {
                const bsModal = bootstrap.Modal.getInstance(modalElement);
                if (bsModal) {
                    bsModal.hide();
                }
            }
        }, 5000);
    }
}

// Initialize only if user is logged in
if (typeof sessionActive !== 'undefined' && sessionActive) {
    resetTimers();
    
    // Reset timers on user activity
    document.addEventListener("mousemove", resetTimers);
    document.addEventListener("keypress", resetTimers);
    document.addEventListener("click", resetTimers);
    document.addEventListener("scroll", resetTimers);
    window.addEventListener("focus", resetTimers);
}
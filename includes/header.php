<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title><?php echo isset($page_title) ? $page_title . ' - RSM Membership' : 'RSM Membership'; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8f9fa;
            -webkit-tap-highlight-color: transparent;
            -webkit-touch-callout: none;
            -webkit-user-select: none;
            user-select: none;
            overflow-x: hidden;
            position: fixed;
            width: 100%;
            height: 100%;
        }
        .wrapper {
            display: flex;
            width: 100%;
            align-items: stretch;
            height: 100%;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
        }
        #content {
            width: 100%;
            min-height: 100vh;
            transition: all 0.3s;
            padding-bottom: 60px; /* Space for mobile bottom nav */
        }
        .alert {
            margin-top: 1rem;
        }
    </style>
    <script>
        // Stability check and error handling system
        let stabilityCheckInterval;
        let lastScrollPosition = 0;
        let lastTouchPosition = { x: 0, y: 0 };
        let isStable = false;
        let errorCount = 0;
        const MAX_ERRORS = 3;
        const STABILITY_CHECK_INTERVAL = 1000; // 1 second
        const STABILITY_THRESHOLD = 10; // pixels
        const STABILITY_DURATION = 10000; // 10 seconds

        function checkStability() {
            const currentScroll = window.scrollY;
            const scrollDiff = Math.abs(currentScroll - lastScrollPosition);
            
            if (scrollDiff > STABILITY_THRESHOLD) {
                errorCount++;
                console.warn(`Stability check failed: Scroll difference ${scrollDiff}px`);
                
                if (errorCount >= MAX_ERRORS) {
                    handleInstability();
                }
            } else {
                errorCount = Math.max(0, errorCount - 1);
            }
            
            lastScrollPosition = currentScroll;
        }

        function handleInstability() {
            // Prevent further instability
            document.body.style.overflow = 'hidden';
            document.body.style.position = 'fixed';
            document.body.style.width = '100%';
            document.body.style.top = `-${window.scrollY}px`;
            
            // Show stability message
            const stabilityMessage = document.createElement('div');
            stabilityMessage.id = 'stability-message';
            stabilityMessage.innerHTML = `
                <div style="
                    position: fixed;
                    top: 50%;
                    left: 50%;
                    transform: translate(-50%, -50%);
                    background: rgba(0, 0, 0, 0.8);
                    color: white;
                    padding: 20px;
                    border-radius: 10px;
                    text-align: center;
                    z-index: 9999;
                ">
                    <p>Stabilizing your view...</p>
                    <div class="progress" style="width: 200px; height: 4px; background: #333; margin: 10px auto;">
                        <div class="progress-bar" style="width: 0%; height: 100%; background: #007bff; transition: width 10s linear;"></div>
                    </div>
                </div>
            `;
            document.body.appendChild(stabilityMessage);

            // Animate progress bar
            const progressBar = stabilityMessage.querySelector('.progress-bar');
            progressBar.style.width = '100%';

            // Reset after 10 seconds
            setTimeout(() => {
                document.body.style.overflow = '';
                document.body.style.position = '';
                document.body.style.width = '';
                document.body.style.top = '';
                stabilityMessage.remove();
                errorCount = 0;
                isStable = true;
            }, STABILITY_DURATION);
        }

        // Prevent unwanted mobile behaviors
        document.addEventListener('DOMContentLoaded', function() {
            // Start stability check
            stabilityCheckInterval = setInterval(checkStability, STABILITY_CHECK_INTERVAL);

            // Prevent double-tap zoom
            document.addEventListener('touchend', function(event) {
                if (!isStable) {
                    event.preventDefault();
                    return;
                }
                event.target.click();
            }, { passive: false });

            // Track touch position
            document.addEventListener('touchmove', function(event) {
                const touch = event.touches[0];
                const touchDiff = Math.abs(touch.clientY - lastTouchPosition.y);
                
                if (touchDiff > STABILITY_THRESHOLD) {
                    errorCount++;
                }
                
                lastTouchPosition = { x: touch.clientX, y: touch.clientY };
            }, { passive: true });

            // Prevent pull-to-refresh
            let touchStartY = 0;
            document.addEventListener('touchstart', function(event) {
                touchStartY = event.touches[0].clientY;
            }, { passive: true });

            document.addEventListener('touchmove', function(event) {
                if (!isStable) {
                    event.preventDefault();
                    return;
                }
                const touchY = event.touches[0].clientY;
                const touchDiff = touchY - touchStartY;
                
                if (window.scrollY === 0 && touchDiff > 0) {
                    event.preventDefault();
                }
            }, { passive: false });

            // Prevent overscroll bounce
            document.body.addEventListener('touchmove', function(event) {
                if (!isStable || event.target.closest('.mobile-bottom-nav')) {
                    event.preventDefault();
                }
            }, { passive: false });

            // Handle mobile bottom nav active state
            const mobileNavLinks = document.querySelectorAll('.mobile-bottom-nav a');
            mobileNavLinks.forEach(link => {
                link.addEventListener('touchstart', function() {
                    if (isStable) {
                        this.style.transform = 'scale(0.95)';
                    }
                });
                link.addEventListener('touchend', function() {
                    if (isStable) {
                        this.style.transform = '';
                    }
                });
            });
        });

        // Clean up on page unload
        window.addEventListener('beforeunload', function() {
            clearInterval(stabilityCheckInterval);
        });
    </script>
    <style>
        /* Add styles for stability message */
        #stability-message {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 9999;
            display: flex;
            justify-content: center;
            align-items: center;
        }
    </style>
</head>
<body>
    <div class="wrapper"> 
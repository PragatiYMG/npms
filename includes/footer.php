    </div>

    <!-- User IP and Location Footer -->
    <?php if (isset($_SESSION['user_id'])): ?>
    <footer class="bg-light border-top py-2 mt-4">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <small class="text-muted">
                        <i class="fas fa-globe me-1"></i>
                        <span id="user-location">Loading location...</span>
                    </small>
                </div>
                <div class="col-md-6 text-end">
                    <small class="text-muted">
                        <i class="fas fa-network-wired me-1"></i>
                        IP: <span id="user-ip"><?php echo getUserIP(); ?></span>
                    </small>
                </div>
            </div>
        </div>
    </footer>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo $basePath; ?>/assets/js/script.js"></script>
    <script>
        // Update current time every second
        function updateTime() {
            const now = new Date();
            const timeString = now.toLocaleTimeString('en-US', {
                hour12: false,
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            });
            document.getElementById('current-time').textContent = timeString;
        }

        // Update time immediately and then every second
        updateTime();
        setInterval(updateTime, 1000);

        // Get user location information
        async function getUserLocation() {
            try {
                const ipElement = document.getElementById('user-ip');
                const locationElement = document.getElementById('user-location');

                if (!ipElement || !locationElement) return;

                const ip = ipElement.textContent.trim();

                // Skip geolocation for localhost/private IPs
                if (ip === '127.0.0.1' || ip === '::1' || ip.startsWith('192.168.') || ip.startsWith('10.') || ip.startsWith('172.')) {
                    locationElement.textContent = 'Local Network';
                    return;
                }

                // Use ipapi.co for geolocation (free, no API key required)
                const response = await fetch(`https://ipapi.co/${ip}/json/`);
                const data = await response.json();

                if (data.error) {
                    locationElement.textContent = 'Location unavailable';
                    return;
                }

                // Format location information
                const locationParts = [];
                if (data.city) locationParts.push(data.city);
                if (data.region) locationParts.push(data.region);
                if (data.country_name) locationParts.push(data.country_name);

                const location = locationParts.length > 0 ? locationParts.join(', ') : 'Unknown location';
                locationElement.textContent = location;

                // Add flag emoji if country code is available
                if (data.country_code) {
                    const flag = getFlagEmoji(data.country_code);
                    locationElement.textContent = `${flag} ${location}`;
                }

            } catch (error) {
                console.error('Error fetching location:', error);
                document.getElementById('user-location').textContent = 'Location unavailable';
            }
        }

        // Convert country code to flag emoji
        function getFlagEmoji(countryCode) {
            const codePoints = countryCode
                .toUpperCase()
                .split('')
                .map(char => 127397 + char.charCodeAt());
            return String.fromCodePoint(...codePoints);
        }

        // Load location when page loads
        if (document.getElementById('user-location')) {
            getUserLocation();
        }
    </script>
</body>
</html>
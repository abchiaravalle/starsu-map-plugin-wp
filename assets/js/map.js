(function($) {
    'use strict';
    
    // Wait for DOM and mapbox to be ready
    $(document).ready(function() {
        if (typeof immersiveMapData === 'undefined' || !immersiveMapData) {
            return;
        }
        
        // Check if map-wrap exists
        if (!$('#map-wrap').length) {
            return;
        }
        
        // Initialize map
        initImmersiveMap();
    });
    
    function initImmersiveMap() {
        const settings = immersiveMapData.settings || {};
        const locations = immersiveMapData.locations || [];
        const salesManagers = immersiveMapData.salesManagers || [];
        const apiKey = immersiveMapData.apiKey || '';
        
        const US_STATE_MAP = {
            AL: 'Alabama', AK: 'Alaska', AZ: 'Arizona', AR: 'Arkansas', CA: 'California',
            CO: 'Colorado', CT: 'Connecticut', DE: 'Delaware', DC: 'District of Columbia',
            FL: 'Florida', GA: 'Georgia', HI: 'Hawaii', ID: 'Idaho', IL: 'Illinois',
            IN: 'Indiana', IA: 'Iowa', KS: 'Kansas', KY: 'Kentucky', LA: 'Louisiana',
            ME: 'Maine', MD: 'Maryland', MA: 'Massachusetts', MI: 'Michigan', MN: 'Minnesota',
            MS: 'Mississippi', MO: 'Missouri', MT: 'Montana', NE: 'Nebraska', NV: 'Nevada',
            NH: 'New Hampshire', NJ: 'New Jersey', NM: 'New Mexico', NY: 'New York',
            NC: 'North Carolina', ND: 'North Dakota', OH: 'Ohio', OK: 'Oklahoma',
            OR: 'Oregon', PA: 'Pennsylvania', RI: 'Rhode Island', SC: 'South Carolina',
            SD: 'South Dakota', TN: 'Tennessee', TX: 'Texas', UT: 'Utah',
            VT: 'Vermont', VA: 'Virginia', WA: 'Washington', WV: 'West Virginia',
            WI: 'Wisconsin', WY: 'Wyoming'
        };
        const STATE_NAME_LOOKUP = {};
        Object.entries(US_STATE_MAP).forEach(([code, name]) => {
            STATE_NAME_LOOKUP[name.toUpperCase()] = code;
        });
        STATE_NAME_LOOKUP['DISTRICT OF COLUMBIA'] = 'DC';
        STATE_NAME_LOOKUP['WASHINGTON DC'] = 'DC';
        STATE_NAME_LOOKUP['WASHINGTON D.C.'] = 'DC';
        
        const COUNTRY_ALIASES = {
            USA: 'United States',
            'UNITED STATES': 'United States',
            'UNITED STATES OF AMERICA': 'United States',
            'US': 'United States',
            MÉXICO: 'Mexico',
            UK: 'United Kingdom',
            ENGLAND: 'United Kingdom',
            SCOTLAND: 'United Kingdom',
            WALES: 'United Kingdom',
            'UNITED ARAB EMIRATES': 'United Arab Emirates',
            KOREA: 'South Korea'
        };
        
        console.log('AC Immersive Map: Initializing...', {
            locationsCount: locations.length,
            salesManagersCount: salesManagers.length,
            hasApiKey: !!apiKey,
            hasSettings: !!settings
        });
        
        if (!apiKey) {
            console.error('AC Immersive Map: Mapbox API key is missing');
            return;
        }
        
        if (locations.length === 0) {
            console.warn('AC Immersive Map: No locations found. Add locations in WordPress Admin > Settings > AC Immersive Map > Locations tab.');
        }
        
        // Set CSS variables from settings (update existing ones set inline in HTML)
        // These update the inline styles if settings have changed, but inline styles prevent flash
        if (settings.brandColor) {
            document.documentElement.style.setProperty('--brand', settings.brandColor);
        }
        if (settings.accentColor) {
            document.documentElement.style.setProperty('--accent', settings.accentColor);
        }
        if (settings.glassColor) {
            document.documentElement.style.setProperty('--glass', settings.glassColor);
        }
        if (settings.borderColor) {
            document.documentElement.style.setProperty('--border', settings.borderColor);
        }
        if (settings.textColor) {
            document.documentElement.style.setProperty('--text', settings.textColor);
        }
        if (settings.bgColor) {
            document.documentElement.style.setProperty('--bg', settings.bgColor);
        }
        if (settings.cardBorderRadius) {
            document.documentElement.style.setProperty('--card-border-radius', settings.cardBorderRadius);
        }
        
        // Mapbox setup
        mapboxgl.accessToken = apiKey;
        const DARK_STYLE = 'mapbox://styles/mapbox/dark-v11';
        const LIGHT_STYLE = 'mapbox://styles/mapbox/light-v11';
        let currentStyle = DARK_STYLE;
        
        // Get map center and zoom from settings
        // WordPress wp_localize_script converts PHP arrays to JS arrays, but we need to ensure it's valid
        let startCenter = [12.5, 42.5]; // Default fallback
        if (settings.mapCenter) {
            if (Array.isArray(settings.mapCenter) && settings.mapCenter.length >= 2) {
                // Valid array format [lon, lat]
                startCenter = [parseFloat(settings.mapCenter[0]) || 12.5, parseFloat(settings.mapCenter[1]) || 42.5];
            } else if (typeof settings.mapCenter === 'object' && settings.mapCenter !== null) {
                // Handle object format from PHP (shouldn't happen with numeric arrays, but just in case)
                const lon = parseFloat(settings.mapCenter[0] || settings.mapCenter.lng || 12.5);
                const lat = parseFloat(settings.mapCenter[1] || settings.mapCenter.lat || 42.5);
                startCenter = [lon, lat];
            }
        }
        const startZoom = parseFloat(settings.zoomLevel) || 2.1;
        
        // Debug log (remove in production if needed)
        console.log('Map center from settings:', settings.mapCenter, '-> Parsed:', startCenter);
        
        const map = new mapboxgl.Map({
            container: 'business-map',
            style: currentStyle,
            center: startCenter,
            zoom: startZoom,
            pitch: 0,
            bearing: 0,
            projection: 'mercator',
            antialias: true,
            fadeDuration: 0
        });
        
        map.addControl(new mapboxgl.NavigationControl({showCompass: false}), 'top-left');
        map.scrollZoom.disable();
        
        // 3D buildings layer
        function whenCompositeReady(cb) {
            if (map.getSource('composite')) return cb();
            function onData(e) {
                if (e.sourceId === 'composite' && e.isSourceLoaded) {
                    map.off('sourcedata', onData);
                    cb();
                }
            }
            map.on('sourcedata', onData);
        }
        
        function add3DBuildings() {
            whenCompositeReady(() => {
                try {
                    const layers = map.getStyle().layers || [];
                    const label = layers.find(l => l.type === 'symbol' && l.layout && l.layout['text-field'])?.id;
                    if (!map.getLayer('3d-buildings')) {
                        map.addLayer({
                            id: '3d-buildings',
                            source: 'composite',
                            'source-layer': 'building',
                            filter: ['==', ['get', 'extrude'], 'true'],
                            type: 'fill-extrusion',
                            minzoom: 14,
                            paint: {
                                'fill-extrusion-color': '#8e93a1',
                                'fill-extrusion-opacity': 0.6,
                                'fill-extrusion-height': ['*', ['coalesce', ['get', 'height'], 10], 1.2],
                                'fill-extrusion-base': ['*', ['coalesce', ['get', 'min_height'], 0], 1.2]
                            }
                        }, label);
                    }
                } catch(e) {}
            });
        }
        
        // Helper function to convert hex to RGB
        function hexToRgb(hex) {
            // Remove # if present
            hex = hex.replace('#', '');
            // Parse hex
            const r = parseInt(hex.substring(0, 2), 16);
            const g = parseInt(hex.substring(2, 4), 16);
            const b = parseInt(hex.substring(4, 6), 16);
            return {r, g, b};
        }
        
        // Get accent color from settings, default to #ff0000
        const accentColor = settings.accentColor || '#ff0000';
        const accentRgb = hexToRgb(accentColor);
        
        // Pulsing marker image
        const SIZE = 100;
        const pulse = {
            width: SIZE,
            height: SIZE,
            data: new Uint8Array(SIZE * SIZE * 4),
            onAdd() {
                const c = document.createElement('canvas');
                c.width = this.width;
                c.height = this.height;
                this.ctx = c.getContext('2d');
            },
            render() {
                const t = (performance.now() % 1000) / 1000;
                const b = SIZE * .15;
                const o = b + SIZE * .25 * t;
                const x = this.ctx;
                x.clearRect(0, 0, SIZE, SIZE);
                x.beginPath();
                x.arc(SIZE/2, SIZE/2, o, 0, 2 * Math.PI);
                // Use accent color with opacity for pulsing effect
                x.fillStyle = `rgba(${accentRgb.r},${accentRgb.g},${accentRgb.b},${1-t})`;
                x.fill();
                x.beginPath();
                x.arc(SIZE/2, SIZE/2, b, 0, 2 * Math.PI);
                // Use accent color for main dot
                x.fillStyle = accentColor;
                x.strokeStyle = '#fff';
                x.lineWidth = 2 + 2 * (1-t);
                x.fill();
                x.stroke();
                this.data = x.getImageData(0, 0, SIZE, SIZE).data;
                map.triggerRepaint();
                return true;
            }
        };
        
        // Helpers
        const emojiMap = c => [0].includes(c) ? '☀️' : [1,2,3].includes(c) ? '🌤️' : [45,48].includes(c) ? '🌫️' : [51,53,55,56,57].includes(c) ? '🌦️' : [61,63,65,80,81,82].includes(c) ? '🌧️' : [66,67,71,73,75,77,85,86].includes(c) ? '❄️' : [95,96,99].includes(c) ? '⛈️' : '🌡️';
        
        const isUSA = (lat, lon) => lat > 24 && lat < 50 && lon > -125 && lon < -66;
        
        const expandBU = s => (s || '').replace(/A&I/g, 'Aerospace & Industrials').replace(/TRP/g, 'Transportation').replace(/Partners/g, 'Partners');
        
        const buIcon = bu => {
            // Use category icons from settings
            const categoryIcons = settings.categoryIcons || {};
            
            // Try to match by exact category name first
            if (categoryIcons[bu]) {
                return categoryIcons[bu];
            }
            
            // Fallback to partial matching
            if (/Aerospace/i.test(bu)) {
                return categoryIcons['Aerospace & Industrials'] || '';
            }
            if (/Partners/i.test(bu)) {
                return categoryIcons['Partners'] || '';
            }
            if (/Transportation/i.test(bu)) {
                return categoryIcons['Transportation'] || '';
            }
            
            // Default icon
            return settings.defaultIcon || '';
        };
        
        const getWx = (lat, lon) => fetch(`https://api.open-meteo.com/v1/forecast?latitude=${lat}&longitude=${lon}&current_weather=true&timezone=auto`)
            .then(r => r.json())
            .then(d => ({cw: d.current_weather, tz: d.timezone || 'UTC'}))
            .catch(() => null);
        
        function composeStatus(lat, lon, tz, code, cTemp) {
            const usa = isUSA(lat, lon) || /^America\//.test(tz || '');
            const time = usa ? new Intl.DateTimeFormat('en-US', {hour: 'numeric', minute: '2-digit', hour12: true, timeZone: tz}).format(new Date()).toLowerCase() : new Intl.DateTimeFormat('en-GB', {hour: '2-digit', minute: '2-digit', hour12: false, timeZone: tz}).format(new Date());
            const f = Math.round((cTemp ?? 0) * 9/5 + 32);
            const tempStr = usa ? `${f}°F` : `${Math.round(cTemp ?? 0)}°C`;
            const icon = emojiMap(code || 0);
            return `${time} | ${icon} ${tempStr}`;
        }
        
        // Address formatting
        function formatAddress(addr) {
            const raw = String(addr || '').replace(/\s+/g, ' ').trim();
            if (!raw) return '';
            const parts = raw.split(',').map(s => s.trim()).filter(Boolean);
            if (parts.length <= 1) return raw;
            let line1 = parts.shift();
            const unitOrNumber = /^(?:\d+[\w-]*|No\.?\s*\d+|Suite\b|Ste\b|Unit\b|Bldg\b|Building\b|Floor\b|Fl\b|Apt\b|#)/i;
            if (parts.length && unitOrNumber.test(parts[0])) {
                line1 += ' ' + parts.shift();
            }
            if (parts.length && /^(?:Suite\b|Ste\b|Unit\b|Bldg\b|Building\b|Floor\b|Fl\b|Apt\b|#)/i.test(parts[0])) {
                line1 += ', ' + parts.shift();
            }
            let line3 = '';
            if (parts.length) {
                line3 = parts.pop();
            }
            const line2 = parts.join(', ').trim();
            return [line1, line2, line3].filter(Boolean).join('<br>');
        }
        
        function normalizeStateCode(code) {
            if (!code) return '';
            return String(code).toUpperCase().trim();
        }
        
        function stateNameToCode(name) {
            if (!name) return '';
            const trimmed = String(name).trim().toUpperCase();
            if (STATE_NAME_LOOKUP[trimmed]) {
                return STATE_NAME_LOOKUP[trimmed];
            }
            const cleaned = trimmed.replace(/^STATE OF\s+/, '');
            return STATE_NAME_LOOKUP[cleaned] || '';
        }
        
        function normalizeCountryName(country) {
            if (!country) return '';
            const trimmed = String(country).trim();
            if (!trimmed) return '';
            const upper = trimmed.toUpperCase();
            if (COUNTRY_ALIASES[upper]) {
                return COUNTRY_ALIASES[upper];
            }
            return trimmed.replace(/\s+/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
        }
        
        function countryKey(country) {
            return normalizeCountryName(country).toUpperCase();
        }
        
        function managerMatchesCoverage(manager, locationStates, locationCountries) {
            if (!manager) return false;
            const managerStates = Array.isArray(manager.states)
                ? manager.states.map(normalizeStateCode).filter(Boolean)
                : [];
            const managerCountryKeys = Array.isArray(manager.countries)
                ? manager.countries.map(countryKey).filter(Boolean)
                : [];
            const legacyRegions = Array.isArray(manager.regions) ? manager.regions : [];
            
            if (locationStates.some(state => managerStates.includes(state))) {
                return true;
            }
            
            if (locationCountries.some(country => managerCountryKeys.includes(countryKey(country)))) {
                return true;
            }
            
            if (legacyRegions.length) {
                const locationCountryKeys = locationCountries.map(countryKey);
                const stateSet = new Set(locationStates);
                return legacyRegions.some(region => {
                    const upper = String(region).toUpperCase().trim();
                    return stateSet.has(upper) || locationCountryKeys.includes(upper);
                });
            }
            
            return false;
        }
        
        // Extract state/country from address
        function extractRegionsFromAddress(address) {
            const result = {
                states: [],
                countries: []
            };
            if (!address) return result;
            const addr = String(address).toUpperCase();
            console.log('[SalesManagers] Parsing address for coverage match', address);
            
            for (const abbr of Object.keys(US_STATE_MAP)) {
                const regex = new RegExp(`(?:^|[,\\s])${abbr}(?:[,\\s]|$|\\d)`, 'i');
                if (regex.test(addr)) {
                    result.states.push(abbr);
                }
            }
            
            Object.keys(STATE_NAME_LOOKUP).forEach(name => {
                if (addr.includes(name)) {
                    const code = STATE_NAME_LOOKUP[name];
                    if (code && !result.states.includes(code)) {
                        result.states.push(code);
                    }
                }
            });
            
            for (const [needle, label] of Object.entries(COUNTRY_ALIASES)) {
                if (addr.includes(needle)) {
                    result.countries.push(label);
                }
            }
            
            result.states = Array.from(new Set(result.states));
            result.countries = Array.from(new Set(result.countries));
            console.log('[SalesManagers] extractRegionsFromAddress result', result);
            return result;
        }
        
        // Match sales managers to a location based on regions
        function getSalesManagersForLocation(address) {
            if (!salesManagers || salesManagers.length === 0) return [];
            const { states: locationStates, countries: locationCountries } = extractRegionsFromAddress(address);
            console.log('[SalesManagers] Matching managers for address', { address, locationStates, locationCountries });
            if (locationStates.length === 0 && locationCountries.length === 0) return [];
            return salesManagers.filter(manager => {
                const matches = managerMatchesCoverage(manager, locationStates, locationCountries);
                if (matches) {
                    console.log('[SalesManagers] Location manager match', {
                        address,
                        managerName: manager.name,
                        managerStates: manager.states,
                        managerCountries: manager.countries
                    });
                }
                return matches;
            });
        }
        
        // Format sales manager HTML for display
        function formatSalesManagerHTML(manager) {
            const photo = manager.photo ? `<img src="${manager.photo}" alt="${manager.name}" style="width: 60px; height: 60px; border-radius: 50%; object-fit: cover; border: 2px solid var(--border);">` : '';
            const name = manager.name || '';
            const title = manager.title ? `<div style="font-size: 0.85em; color: rgba(255,255,255,0.7); margin-top: 4px;">${manager.title}</div>` : '';
            const email = manager.email ? `<a href="mailto:${manager.email}" style="color: #fff; text-decoration: underline; font-size: 0.9em;">${manager.email}</a>` : '';
            const phone = manager.phone ? `<a href="${telHref(manager.phone)}" style="color: #fff; text-decoration: underline; font-size: 0.9em;">${manager.phone}</a>` : '';
            const coverageParts = [];
            if (manager.states && manager.states.length) {
                coverageParts.push(`States: ${manager.states.join(', ')}`);
            }
            if (manager.countries && manager.countries.length) {
                coverageParts.push(`Countries: ${manager.countries.join(', ')}`);
            }
            const legacyRegions = (!coverageParts.length && manager.regions && manager.regions.length)
                ? manager.regions.join(', ')
                : '';
            const coverage = coverageParts.length
                ? `<div style="font-size: 0.85em; color: rgba(255,255,255,0.7); margin-top: 4px;">${coverageParts.join(' • ')}</div>`
                : (legacyRegions ? `<div style="font-size: 0.85em; color: rgba(255,255,255,0.7); margin-top: 4px;">${legacyRegions}</div>` : '');
            
            return `<div class="sales-manager-item" style="display: flex; gap: 12px; padding: 12px; margin-bottom: 12px; background: rgba(255,255,255,0.05); border-radius: 8px; border: 1px solid var(--border);">
                ${photo ? `<div style="flex-shrink: 0;">${photo}</div>` : ''}
                <div style="flex: 1;">
                    <div style="font-weight: 600; color: #fff;">${name}</div>
                    ${title}
                    ${coverage}
                    ${email ? `<div style="margin-top: 6px;">${email}</div>` : ''}
                    ${phone ? `<div style="margin-top: 4px;">${phone}</div>` : ''}
                </div>
            </div>`;
        }
        
        function formatBULabel(bu, buHq) {
            const B = (bu || '').trim();
            let H = (buHq || '').trim();
            if (!B && !H) return '';
            const hLower = H.toLowerCase();
            if (/\bcorp\b|corporate/i.test(H)) {
                return 'Worldwide Headquarters';
            }
            if (H === 'Aerospace partner') {
                return 'Aerospace partner';
            }
            if (!H) return B;
            if (H.toLowerCase().startsWith(B.toLowerCase())) return H;
            H = H.replace(/^(Aerospace\s*&\s*Industrials|Transportation)\s*/i, '').trim();
            return B && H ? `${B} ${H}` : B || H;
        }
        
        // Phone helpers
        const PHONE_MAP = [
            ['Bydgoszcz, Poland', '(48) 52 262 16 76'],
            ['Shanghai', '(86) 510 88553757'],
            ['Zhongshan', '(86) 510 88553757'],
            ['Greenville, SC', '864-288-1025'],
            ['Siegen, Germany', '(49) 271 3983-0'],
            ['Amsterdam, Netherlands', '(31) 20 4966026'],
            ['Sturtevant, WI', '(262) 884-2890'],
            ['Grand Rapids, MI, 49505', '(616) 234-1200'],
            ['Shelby Township, MI, 48315', '(586) 314-0020'],
            ['Bristol SW', '(44) 117 9077403'],
            ['Brugge, Belgium', '(32) 50 40 85 40'],
            ['Auburn Hills, MI', '(248) 590-0450'],
            ['Three Rivers, MI', '(269) 279-5128'],
            ['Grand Rapids, MI 49512', '(616) 234-1200'],
            ['Bristol, CT', '+1 (860) 583-9100']
        ];
        
        function findPhoneForAddress(address) {
            const addr = String(address || '');
            for (const [needle, phone] of PHONE_MAP) {
                if (addr.indexOf(needle) !== -1) {
                    return phone;
                }
            }
            return '';
        }
        
        // Function to extract UTM parameters from current URL
        function getUTMParams() {
            try {
                const url = new URL(window.location.href);
                const utmParams = {};
                // Common UTM parameters
                const utmKeys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id'];
                utmKeys.forEach(key => {
                    const value = url.searchParams.get(key);
                    if (value) {
                        utmParams[key] = value;
                    }
                });
                // Also check for any other UTM-related parameters
                url.searchParams.forEach((value, key) => {
                    if (key.toLowerCase().startsWith('utm_') && !utmParams[key]) {
                        utmParams[key] = value;
                    }
                });
                return utmParams;
            } catch(e) {
                return {};
            }
        }
        
        // Function to append UTM parameters to a URL
        function appendUTMToURL(url) {
            if (!url || url === 'javascript:void(0)' || !url.startsWith('http')) {
                return url;
            }
            try {
                const utmParams = getUTMParams();
                if (Object.keys(utmParams).length === 0) {
                    return url;
                }
                const urlObj = new URL(url);
                // Only append UTM params that aren't already in the URL
                Object.keys(utmParams).forEach(key => {
                    if (!urlObj.searchParams.has(key)) {
                        urlObj.searchParams.set(key, utmParams[key]);
                    }
                });
                return urlObj.toString();
            } catch(e) {
                return url;
            }
        }
        
        function telHref(phone) {
            let digits = String(phone || '').replace(/[^0-9+]/g, '');
            if (digits.startsWith('00')) digits = '+' + digits.slice(2);
            if (!digits.startsWith('+')) {
                if (digits.length === 11 && digits.startsWith('1')) digits = '+' + digits;
                else if (digits.length === 10) digits = '+1' + digits;
                else digits = '+' + digits;
            }
            return `tel:${digits}`;
        }
        
        // Link mapping (simplified - you can expand this)
        const LINK_MAP = [
            // Add your link mappings here if needed
        ];
        
        function resolveLink(label) {
            if (!label) return null;
            const clean = String(label).toLowerCase().replace(/\s+/g, ' ').trim();
            let best = null, bestScore = 0;
            for (const [name, url] of LINK_MAP) {
                const n = name.toLowerCase();
                let score = 0;
                if (clean === n) score = 100;
                else if (clean.includes(n)) score = 90;
                else if (n.includes(clean)) score = 80;
                else {
                    const a = new Set(clean.split(/[^a-z0-9&+/-]+/));
                    const b = new Set(n.split(/[^a-z0-9&+/-]+/));
                    let inter = 0;
                    a.forEach(t => { if (b.has(t)) inter++; });
                    score = inter * 10;
                }
                if (score > bestScore) {
                    bestScore = score;
                    best = url;
                }
            }
            return best || null;
        }
        
        // Build features from locations
        function parseCoords(s) {
            if (!s || typeof s !== 'string') {
                console.warn('AC Immersive Map: Invalid coordinates:', s);
                return null; // Return null instead of fallback
            }
            const parts = String(s).split(',').map(v => parseFloat(v.trim()));
            if (parts.length !== 2 || isNaN(parts[0]) || isNaN(parts[1])) {
                console.warn('AC Immersive Map: Invalid coordinate format:', s);
                return null; // Return null instead of fallback
            }
            const lat = parts[0];
            const lon = parts[1];
            // Validate ranges
            if (lat < -90 || lat > 90 || lon < -180 || lon > 180) {
                console.warn('AC Immersive Map: Coordinates out of range:', s);
                return null; // Return null instead of fallback
            }
            return {lat: lat, lon: lon};
        }
        
        let feats = [];
        const WX_CACHE = new Map();
        
        function wxKey(lat, lon) {
            return `${lat.toFixed(4)},${lon.toFixed(4)}`;
        }
        
        function buildFeatures() {
            return locations
                .map((r, i) => {
                    const coords = parseCoords(r.coords);
                    
                    // Skip locations with invalid or missing coordinates
                    if (!coords || !coords.lat || !coords.lon) {
                        console.warn('AC Immersive Map: Skipping location with invalid coordinates:', r.title || r.address);
                        return null;
                    }
                    
                    const {lat, lon} = coords;
                    
                    const buFull = expandBU(r.bu || '');
                    const buHqFull = expandBU(r.buHq || '');
                    const buEffective = (buFull && (buFull.startsWith('Transportation') || buFull.startsWith('Aerospace') || buFull.startsWith('Partners'))) ? buFull
                        : (/^Transportation/i.test(buHqFull) ? 'Transportation'
                            : (/^Aerospace\s*&\s*Industrials/i.test(buHqFull) ? 'Aerospace & Industrials'
                            : (/^Partners/i.test(buHqFull) ? 'Partners' : '')));
                    const phone = r.phone || findPhoneForAddress(r.address) || '';
                    const cached = WX_CACHE.get(wxKey(lat, lon));
                    return {
                        type: 'Feature',
                        id: i + 1,
                        geometry: {type: 'Point', coordinates: [lon, lat]},
                        properties: {
                            _id: i + 1,
                            lat,
                            lon,
                            address: r.address || '',
                            phone: phone,
                            bu: buFull || '',
                            buHq: buHqFull || '',
                            buEffective: buEffective || '',
                            linkLabel: r.linkLabel || '',
                            links: r.links || null,
                            linksHeader: r.linksHeader || null,
                            title: r.title || '',
                            heading: r.title || '',
                            video: r.video || '',
                            logo: r.logo || '',
                            status: cached?.status || '',
                            wx: !!cached
                        }
                    };
                })
                .filter(f => f !== null); // Remove null entries (invalid coordinates)
        }
        
        // Add source + layer
        function wireLayers() {
            try {
                if (!map.hasImage('pulse')) map.addImage('pulse', pulse, {pixelRatio: 2});
            } catch(e) {}
            feats = buildFeatures();
            const fc = {type: 'FeatureCollection', features: feats};
            if (!map.getSource('biz')) {
                map.addSource('biz', {type: 'geojson', data: fc});
                map.addLayer({
                    id: 'biz',
                    type: 'symbol',
                    source: 'biz',
                    layout: {
                        'icon-image': 'pulse',
                        'icon-size': .6,
                        'icon-allow-overlap': true
                    }
                });
            } else {
                map.getSource('biz').setData(fc);
            }
            const ct = document.getElementById('countTotal');
            // Update total count based on current filter (default is locations)
            let totalCount = 0;
            if (currentFilter === 'locations') {
                totalCount = feats.length;
            } else if (currentFilter === 'global-reps') {
                totalCount = hardcodedSalesManagers.filter(m => 
                    (!m.states || m.states.length === 0) && 
                    (!m.countries || m.countries.length === 0)
                ).length;
            } else if (currentFilter === 'outside-reps') {
                totalCount = hardcodedSalesManagers.filter(m => 
                    (m.states && m.states.length > 0) || 
                    (m.countries && m.countries.length > 0)
                ).length;
            }
            if (ct) ct.textContent = totalCount;
            
            // Update marker visibility based on current mode
            updateMarkerVisibility();
            
            buildList();
            applyMapFilter();
            if (settings.showWeather) {
                preloadWeatherAll();
            }
        }
        
        // Popup content
        function popupHTML(p) {
            const buLbl = formatBULabel(p.bu, p.buHq);
            const iconClass = buIcon(buLbl);
            const buBadge = buLbl ? `<div class="popup-badge"><i class="fa-solid ${iconClass}"></i><span>${buLbl}</span></div>` : '';
            const previewSrc = p.video ? (p.video + (p.video.includes('?') ? '&' : '?') + 'autoplay=1&muted=1&controls=0') : '';
            const videoBlock = p.video ? `<div class="popup-video" data-src="${p.video}"><iframe src="${previewSrc}" loading="lazy" allow="accelerometer; gyroscope; autoplay; encrypted-media; picture-in-picture;" allowfullscreen="true"></iframe><div class="pv-icon"></div></div>` : '';
            const logoBlock = p.logo ? `<div class="popup-logo" style="margin:0 0 12px;text-align:center;"><img src="${p.logo}" alt="Partner logo" style="max-width:200px;max-height:100px;object-fit:contain;"></div>` : '';
            const addr = `<p class="popup-address">${formatAddress(p.address)}</p>`;
            // Display location title - use title_override if available, otherwise use title/heading
            const locationTitle = p.title_override || p.title || p.heading || '';
            const titleDisplay = locationTitle ? `<h3 class="popup-title">${locationTitle}</h3>` : '';
            // Keep the BU-based title as fallback if no location title exists
            const buTitle = !locationTitle ? `<h3 class="popup-title">${p.buHq === 'Aerospace partner' ? 'Bauer' : (p.bu || '') + (p.bu ? ' Site' : '')}</h3>` : '';
            const center = p.title ? `<p class="popup-sub"><span class="popup-section">Center of technical excellence</span><br>${p.title}</p>` : '';
            // Handle links - only show if links array exists and has items
            let linkBadges = '';
            let linkHeader = p.linksHeader || '';
            let hasLinks = false;
            
            if (p.links && Array.isArray(p.links) && p.links.length > 0) {
                // Use links array
                hasLinks = true;
                linkBadges = p.links.map(link => {
                    let url = link.url || 'javascript:void(0)';
                    // Normalize URL - add https:// if missing
                    if (url && url !== 'javascript:void(0)' && !url.match(/^https?:\/\//i)) {
                        url = 'https://' + url;
                    }
                    // Append UTM parameters
                    url = appendUTMToURL(url);
                    const isExternal = url.startsWith('http');
                    const target = isExternal ? ' target="_blank" rel="noopener"' : '';
                    return `<a href="${url}"${target} class="badge" style="margin-right: 8px; margin-bottom: 4px; display: inline-block; text-decoration: none; color: var(--accent);">Visit website</a>`;
                }).join('');
            }
            
            const linkRow = hasLinks ? `<div class="popup-section"><span class="popup-label" style="color:var(--accent)!important;font-weight:800!important;display:inline!important">${linkHeader}</span><br>${linkBadges}</div><div class="py-1"></div><hr><div class="py-1"></div>` : '';
            const phoneRow = p.phone ? `<div class="popup-section"><span class="popup-label">Phone:</span> <a class="popup-link" style="color:#fff!important;font-weight:800;text-decoration:underline!important" href="${telHref(p.phone)}">${p.phone}</a></div>` : '';
            
            // Get sales managers for this location
            const matchingManagers = getSalesManagersForLocation(p.address);
            const salesManagersRow = matchingManagers.length > 0 ? 
                `<div class="py-1"></div><hr><div class="py-1"></div><div class="popup-section"><span class="popup-label" style="color:var(--accent)!important;font-weight:800!important;display:block!important;margin-bottom:12px;">Sales Managers</span>${matchingManagers.map(formatSalesManagerHTML).join('')}</div>` : '';
            
            const bottom = settings.showWeather ? `<div class="popup-bottom"><span class="status">${p.status || ''}</span></div>` : '';
            const mapsUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(p.address || '')}`;
            const ctaClasses = settings.ctaClasses || 'map-cta-btn';
            const drivingDirectionsText = settings.drivingDirectionsText || 'Driving directions';
            const driveBtn = `<a class="${ctaClasses} mb-4 " href="${mapsUrl}" target="_blank" rel="noopener">${drivingDirectionsText}</a>`;
            // Use titleDisplay (location title) if available, otherwise fall back to buTitle
            const finalTitle = titleDisplay || buTitle;
            return `<div class="popup-cap"></div><div class="popup-inner">${buBadge}${finalTitle}${videoBlock}${logoBlock}${addr}${driveBtn}${linkRow}${phoneRow}${salesManagersRow}</div>${bottom}`;
        }
        
        function animateOpen(popup) {
            const el = popup.getElement?.() || document.querySelector('.mapboxgl-popup:last-child');
            if (!el) return;
            const c = el.querySelector('.mapboxgl-popup-content');
            if (c) {
                c.classList.remove('popup-exit');
                void c.offsetWidth;
                c.classList.add('popup-enter');
            }
        }
        
        function animateClose(popup, done) {
            const el = popup.getElement?.() || document.querySelector('.mapboxgl-popup:last-child');
            if (!el) {
                done();
                return;
            }
            const c = el.querySelector('.mapboxgl-popup-content');
            if (!c) {
                done();
                return;
            }
            c.classList.remove('popup-enter');
            c.classList.add('popup-exit');
            c.addEventListener('animationend', () => done(), {once: true});
        }
        
        // Sidebar list
        const listEl = document.getElementById('list');
        const searchEl = document.getElementById('searchBox');
        const buFilterEl = document.getElementById('buFilter');
        const cv = document.getElementById('countVisible');
        const ct = document.getElementById('countTotal');
        
        // Tab filter state
        let currentFilter = 'locations'; // 'locations', 'global-reps', 'outside-reps'
        
        // Helper function to get headshot photo URL
        function getHeadshotPhoto(name) {
            // Convert name to filename format: "First Last" -> "First_Last.jpeg"
            // Handle special case: "Russ Nagy St." -> "Russ_Nagy_St" (remove period before extension)
            let filename = name.replace(/\s+/g, '_');
            // Remove trailing period if present (before adding .jpeg extension)
            filename = filename.replace(/\.$/, '');
            filename = filename + '.jpeg';
            return '/wp-content/uploads/2025/headshots/' + filename;
        }
        
        // Hardcoded sales managers
        const hardcodedSalesManagers = [
            {
                name: 'Noah Cantara',
                title: 'Area Sales Manager',
                email: 'ncantara@star-su.com',
                phone: '(248) 804-7257',
                states: ['AK', 'AZ', 'CA', 'HI', 'ID', 'MT', 'NV', 'NM', 'OR', 'UT', 'WA', 'WY'],
                photo: getHeadshotPhoto('Noah Cantara')
            },
            {
                name: 'Chris Cella',
                title: 'Application Engineer Mgr.',
                email: 'ccella@star-su.com',
                phone: '(847) 347-0208',
                states: ['IL', 'ME', 'MD', 'MA', 'NH', 'NJ', 'NY', 'PA', 'RI', 'VT'],
                photo: getHeadshotPhoto('Chris Cella')
            },
            {
                name: 'Rey Frey',
                title: 'Area Sales Manager',
                email: 'rfrey@star-su.com',
                phone: '(248) 885-5320',
                states: ['MI'],
                photo: getHeadshotPhoto('Rey Frey')
            },
            {
                name: 'Matt Gross',
                title: 'Area Sales Manager',
                email: 'mgross@star-su.com',
                phone: '(224) 250-8488',
                states: ['KY', 'WV'],
                photo: getHeadshotPhoto('Matt Gross')
            },
            {
                name: 'Rodney Howard',
                title: 'Area Sales Manager',
                email: 'rhoward@star-su.com',
                phone: '(704) 907-3892',
                states: ['AL', 'FL', 'GA', 'NC', 'SC', 'VA', 'TN'],
                photo: getHeadshotPhoto('Rodney Howard')
            },
            {
                name: 'David Johnson',
                title: 'Area Sales Manager',
                email: 'djohnson@star-su.com',
                phone: '(231) 670-4315',
                states: ['MI'],
                photo: getHeadshotPhoto('David Johnson')
            },
            {
                name: 'Michael Kowalsky',
                title: 'Area Sales Manager',
                email: 'mkowalsky@star-su.com',
                phone: '(414) 581-9873',
                states: ['IL', 'MI', 'WI'],
                photo: getHeadshotPhoto('Michael Kowalsky')
            },
            {
                name: 'Dan Larsen',
                title: 'Area Sales Manager',
                email: 'dlarsen@star-su.com',
                phone: '(317) 696-3787',
                states: ['IL', 'IN'],
                photo: getHeadshotPhoto('Dan Larsen')
            },
            {
                name: 'Erik Simpson',
                title: 'Area Sales Manager',
                email: 'esimpson@star-su.com',
                phone: '(224) 612-2790',
                states: ['MI'],
                photo: getHeadshotPhoto('Erik Simpson')
            },
            {
                name: 'John Simpson',
                title: 'Machine Sales Manager',
                email: 'jsimpson@star-su.com',
                phone: '(248) 766-7456',
                states: [],
                photo: getHeadshotPhoto('John Simpson')
            },
            {
                name: 'Brad Walburn',
                title: 'Key Account Manager',
                email: 'bwalburn@star-su.com',
                phone: '(317) 903-9698',
                states: ['MI'],
                photo: getHeadshotPhoto('Brad Walburn')
            },
            {
                name: 'Russ Nagy St.',
                title: 'Area Sales Manager',
                email: 'rnagy@star-su.com',
                phone: '(847) 867-9758',
                states: ['AR', 'IL', 'LA', 'MO', 'MS', 'OK', 'TX'],
                photo: getHeadshotPhoto('Russ Nagy St.')
            },
            {
                name: 'Tim Murdock',
                title: 'Key Account Manager',
                email: 'tmurdock@star-su.com',
                phone: '(734) 790-9926',
                states: ['MI'],
                photo: getHeadshotPhoto('Tim Murdock')
            },
            {
                name: 'Rick Falgiatano',
                title: 'Bus. Development Mgr.',
                email: 'rfalgiatano@star-su.com',
                phone: '(224) 545-3070',
                states: ['CT', 'DE', 'ME', 'MD', 'MA', 'MN', 'NH', 'NJ', 'NY', 'ND', 'PA', 'RI', 'SD'],
                photo: getHeadshotPhoto('Rick Falgiatano')
            },
            {
                name: 'Erik Camacho',
                title: 'Area Sales Manager',
                email: 'ecamacho@star-su.com',
                phone: '(011 52) 442-140-6803',
                countries: ['Mexico'],
                regions: ['Southern Mexico'],
                photo: getHeadshotPhoto('Erik Camacho')
            },
            {
                name: 'Friedrich Freitag',
                title: 'Round Tool Specialist',
                email: 'ffreitag@star-su.com',
                phone: '(011 52) 442-217-3445',
                countries: ['Mexico'],
                regions: ['Mex. National Accounts'],
                photo: getHeadshotPhoto('Friedrich Freitag')
            },
            {
                name: 'Ernesto Guzman',
                title: 'Area Sales Manager',
                email: 'eguzman@star-su.com',
                phone: '(011 52) 844-455-0386',
                countries: ['Mexico'],
                regions: ['Northern Mexico'],
                photo: 'https://picsum.photos/seed/ernesto/200/200' // No headshot available
            },
            {
                name: 'José Luis Mora López',
                title: 'Sales Applications Eng.',
                email: 'jmora@star-su.com',
                phone: '',
                countries: ['Mexico'],
                regions: ['Central Mexico'],
                photo: 'https://picsum.photos/seed/jose-luis/200/200' // No headshot available
            },
            {
                name: 'Scott Lukomski',
                title: 'Director of Sales Star SU',
                email: 'slukomski@star-su.com',
                phone: '(248) 231-7120',
                states: [],
                countries: [],
                regions: [],
                photo: getHeadshotPhoto('Aaron Remsing')
            },
            {
                name: 'Aaron Remsing',
                title: 'Tool Grinding Product Mgr.',
                email: 'aremsingjr@starcutter.com',
                phone: '(704) 907-3892',
                states: [],
                countries: [],
                regions: [],
                photo: getHeadshotPhoto('Scott Lukomski')
            },
            {
                name: 'Rick Rickert',
                title: 'Round Tool Product Mgr.',
                email: 'rrickert@star-su.com',
                phone: '(810) 820-0112',
                states: [],
                countries: [],
                regions: [],
                photo: getHeadshotPhoto('Rick Rickert')
            },
            {
                name: 'Rick Yan',
                title: 'Gear Tool Product Mgr.',
                email: 'ryan@star-su.com',
                phone: '(248) 442-8056',
                states: [],
                countries: [],
                regions: [],
                photo: getHeadshotPhoto('Rick Yan')
            }
        ];
        
        function haversineKm(aLng, aLat, bLng, bLat) {
            const R = 6371;
            const dLat = (bLat - aLat) * Math.PI / 180;
            const dLng = (bLng - aLng) * Math.PI / 180;
            const s1 = Math.sin(dLat/2);
            const s2 = Math.sin(dLng/2);
            const t = s1 * s1 + Math.cos(aLat * Math.PI / 180) * Math.cos(bLat * Math.PI / 180) * s2 * s2;
            return 2 * R * Math.asin(Math.min(1, Math.sqrt(t)));
        }
        
        function listItemHTML(f) {
            const p = f.properties;
            const buLbl = formatBULabel(p.bu, p.buHq);
            const statusId = `status-${p._id}`;
            const linkURL = resolveLink(p.linkLabel) || 'javascript:void(0)';
            const formattedAddress = formatAddress(p.address);
            const displayTitle = p.buHq === 'Aerospace partner' ? 'Bauer' : (p.heading || p.title || buLbl || '');
            return `<li class="sb-item" data-id="${p._id}">
                <h4 class="sb-title" style="display:block!important;font-size:18px!important;">${displayTitle}</h4>
                <p class="sb-meta">
                    ${buLbl ? `<span class="badge">${buLbl}</span>` : ''}
                    <span class="sb-line">${formattedAddress}</span>
                    ${(() => {
                        let linkBadges = '';
                        let linkHeader = p.linksHeader || '';
                        let hasLinks = false;
                        
                        if (p.links && Array.isArray(p.links) && p.links.length > 0) {
                            hasLinks = true;
                            linkBadges = p.links.map(link => {
                                let url = link.url || 'javascript:void(0)';
                                // Normalize URL - add https:// if missing
                                if (url && url !== 'javascript:void(0)' && !url.match(/^https?:\/\//i)) {
                                    url = 'https://' + url;
                                }
                                // Append UTM parameters
                                url = appendUTMToURL(url);
                                const isExternal = url.startsWith('http');
                                const target = isExternal ? ' target="_blank" rel="noopener"' : '';
                                return `<a href="${url}"${target} class="badge" style="margin-right: 6px; margin-bottom: 2px; display: inline-block; text-decoration: none; color: var(--accent);">Visit website</a>`;
                            }).join('');
                        }
                        
                        return hasLinks ? `<span class="sb-line"><span style="color:var(--accent)!important;font-weight:800!important;display:inline!important">${linkHeader}</span><br>${linkBadges}</span>` : '';
                    })()}
                    ${p.phone ? `<span class="sb-line"><span style="color:var(--accent)!important;font-weight:800!important">Phone:</span> <a class="sb-link" href="${telHref(p.phone)}">${p.phone}</a></span>` : ''}
                    ${settings.showWeather ? `<span class="sb-line"><span id="${statusId}" class="status-holder${p.status ? ' pop-in' : ''}">${p.status || ''}</span></span>` : ''}
                </p>
            </li>`;
        }
        
        // Function to get center coordinates for a state
        function getStateCenterCoords(stateCode) {
            const stateCenters = {
                'AK': [-152.4044, 61.3707], 'AL': [-86.9023, 32.8067], 'AR': [-92.3732, 34.9697],
                'AZ': [-111.4312, 33.7298], 'CA': [-119.6816, 36.1162], 'CO': [-105.3111, 39.0598],
                'CT': [-72.7554, 41.5978], 'DC': [-77.0369, 38.9072], 'DE': [-75.5071, 39.3185],
                'FL': [-81.7600, 27.7663], 'GA': [-83.6431, 33.0406], 'HI': [-157.4983, 21.0943],
                'IA': [-93.0977, 42.0115], 'ID': [-114.4788, 44.2405], 'IL': [-88.9817, 40.3495],
                'IN': [-86.2604, 39.8494], 'KS': [-96.7265, 38.5266], 'KY': [-84.6701, 37.6681],
                'LA': [-91.8749, 31.1695], 'MA': [-71.5302, 42.2302], 'MD': [-76.6413, 39.0639],
                'ME': [-69.3819, 44.6939], 'MI': [-84.5555, 43.3266], 'MN': [-93.9196, 45.6945],
                'MO': [-92.2896, 38.4561], 'MS': [-89.6678, 32.7416], 'MT': [-110.4544, 46.9219],
                'NC': [-80.8431, 35.6301], 'ND': [-99.7840, 47.5289], 'NE': [-98.2680, 41.1254],
                'NH': [-71.5639, 43.4525], 'NJ': [-74.5210, 40.2989], 'NM': [-106.2371, 34.8405],
                'NV': [-117.0554, 38.3135], 'NY': [-74.2179, 42.1657], 'OH': [-82.9071, 40.3888],
                'OK': [-96.9289, 35.5653], 'OR': [-122.0709, 44.5720], 'PA': [-77.2098, 40.5908],
                'RI': [-71.5115, 41.6809], 'SC': [-80.9450, 33.8569], 'SD': [-99.4388, 44.2998],
                'TN': [-86.6923, 35.7478], 'TX': [-97.5631, 31.0545], 'UT': [-111.8910, 40.1500],
                'VA': [-78.1690, 37.7693], 'VT': [-72.7107, 44.0459], 'WA': [-121.4906, 47.4009],
                'WI': [-89.6165, 44.2685], 'WV': [-80.9545, 38.4912], 'WY': [-107.3025, 42.7559]
            };
            return stateCenters[stateCode] || null;
        }
        
        // Get country center coordinates
        function getCountryCenterCoords(country) {
            const countryCenters = {
                'Mexico': [-102.5528, 23.6345] // Center of Mexico
            };
            return countryCenters[country] || null;
        }
        
        // Function to zoom to a sales manager's coverage area
        // Function to highlight all countries in the world (for global coverage)
        function highlightAllCountries() {
            // Clear any existing country highlight
            clearCountryHighlight();
            
            console.log('highlightAllCountries called - highlighting entire world');
            
            // Small delay to ensure previous highlight is cleared
            setTimeout(() => {
                // If style is already loaded, add layer immediately
                if (map.isStyleLoaded()) {
                    addAllCountriesHighlightLayer();
                } else {
                    // Wait for map to be ready
                    map.once('style.load', () => {
                        addAllCountriesHighlightLayer();
                    });
                }
            }, 50);
        }
        
        // Function to add highlight layer for all countries
        function addAllCountriesHighlightLayer() {
            try {
                console.log('Adding highlight layer for all countries');
                
                // Ensure we clear everything first
                clearCountryHighlight();
                
                // Double-check removal
                if (map.getLayer('country-highlight-border')) {
                    try { map.removeLayer('country-highlight-border'); } catch(e) {}
                }
                if (map.getLayer('country-highlight')) {
                    try { map.removeLayer('country-highlight'); } catch(e) {}
                }
                if (map.getSource('country-highlight')) {
                    try { map.removeSource('country-highlight'); } catch(e) {}
                }
                
                // Try multiple GeoJSON sources for countries
                const countryGeoJsonSources = [
                    'https://raw.githubusercontent.com/holtzy/D3-graph-gallery/master/DATA/world.geojson',
                    'https://raw.githubusercontent.com/datasets/geo-boundaries-world-110m/master/countries.geojson'
                ];
                
                let sourceIndex = 0;
                
                const tryNextSource = () => {
                    if (sourceIndex >= countryGeoJsonSources.length) {
                        console.warn('All country GeoJSON sources failed, trying Mapbox boundaries fallback');
                        tryMapboxAllCountries();
                        return;
                    }
                    
                    const countryGeoJsonUrl = countryGeoJsonSources[sourceIndex];
                    console.log(`Trying country GeoJSON source ${sourceIndex + 1}: ${countryGeoJsonUrl}`);
                    
                    fetch(countryGeoJsonUrl)
                        .then(response => {
                            if (!response.ok) {
                                throw new Error(`HTTP ${response.status}`);
                            }
                            return response.json();
                        })
                        .then(data => {
                            console.log('Loaded world GeoJSON with', data.features.length, 'countries');
                            
                            // Use ALL features (all countries)
                            const allCountriesGeoJson = {
                                type: 'FeatureCollection',
                                features: data.features
                            };
                            
                            // Always create a new source to avoid stale data
                            if (map.getSource('country-highlight')) {
                                try {
                                    map.removeSource('country-highlight');
                                } catch(e) {
                                    console.warn('Error removing old country source:', e);
                                }
                            }
                            
                            // Add fresh source with all countries GeoJSON
                            map.addSource('country-highlight', {
                                type: 'geojson',
                                data: allCountriesGeoJson
                            });
                            
                            console.log('Created country source with', allCountriesGeoJson.features.length, 'countries');
                            
                            // Find a good layer to insert before
                            const layers = map.getStyle().layers || [];
                            const labelLayer = layers.find(l => 
                                l.type === 'symbol' && 
                                (l.id.includes('label') || l.id.includes('place'))
                            )?.id;
                            
                            const insertBefore = labelLayer || undefined;
                            
                            // Remove existing layers if they exist
                            if (map.getLayer('country-highlight')) {
                                map.removeLayer('country-highlight');
                            }
                            if (map.getLayer('country-highlight-border')) {
                                map.removeLayer('country-highlight-border');
                            }
                            
                            // Add fill layer (no filter - shows all countries)
                            map.addLayer({
                                id: 'country-highlight',
                                type: 'fill',
                                source: 'country-highlight',
                                paint: {
                                    'fill-color': accentColor,
                                    'fill-opacity': 0.3
                                }
                            }, insertBefore);
                            
                            // Add border layer (no filter - shows all countries)
                            map.addLayer({
                                id: 'country-highlight-border',
                                type: 'line',
                                source: 'country-highlight',
                                paint: {
                                    'line-color': accentColor,
                                    'line-width': 2,
                                    'line-opacity': 0.9
                                }
                            }, insertBefore);
                            
                            console.log('All countries highlight layers added successfully');
                        })
                        .catch(error => {
                            console.warn(`Error with country source ${sourceIndex + 1}:`, error);
                            sourceIndex++;
                            tryNextSource();
                        });
                };
                
                // Start trying sources
                tryNextSource();
                
            } catch (e) {
                console.error('Could not add all countries highlight layer:', e);
            }
        }
        
        // Fallback function to try Mapbox boundaries for all countries
        function tryMapboxAllCountries() {
            try {
                const sourceId = 'boundaries-adm0';
                const sourceLayer = 'boundaries_admin_0';
                
                // Try to add boundaries source
                if (!map.getSource(sourceId)) {
                    map.addSource(sourceId, {
                        type: 'vector',
                        url: 'mapbox://mapbox.boundaries-adm0-v3'
                    });
                }
                
                // No filter - show all countries
                const filter = null;
                
                // Wait for source and add layers
                const tryAdd = () => {
                    const source = map.getSource(sourceId);
                    if (source && source.loaded) {
                        // Add layers similar to country highlighting
                        const layers = map.getStyle().layers || [];
                        const labelLayer = layers.find(l => 
                            l.type === 'symbol' && 
                            (l.id.includes('label') || l.id.includes('place'))
                        )?.id;
                        
                        const insertBefore = labelLayer || undefined;
                        
                        map.addLayer({
                            id: 'country-highlight',
                            type: 'fill',
                            source: sourceId,
                            'source-layer': sourceLayer,
                            filter: filter, // null = all countries
                            paint: {
                                'fill-color': accentColor,
                                'fill-opacity': 0.3
                            }
                        }, insertBefore);
                        
                        map.addLayer({
                            id: 'country-highlight-border',
                            type: 'line',
                            source: sourceId,
                            'source-layer': sourceLayer,
                            filter: filter, // null = all countries
                            paint: {
                                'line-color': accentColor,
                                'line-width': 2,
                                'line-opacity': 0.9
                            }
                        }, insertBefore);
                        return true;
                    }
                    return false;
                };
                
                if (!tryAdd()) {
                    map.once('sourcedata', (e) => {
                        if (e.sourceId === sourceId && e.isSourceLoaded) {
                            tryAdd();
                        }
                    });
                }
            } catch (e) {
                console.error('Mapbox all countries boundaries fallback failed:', e);
            }
        }
        
        // Function to highlight countries on the map
        function highlightCountries(countries) {
            // Clear any existing country highlight
            clearCountryHighlight();
            
            if (!countries || countries.length === 0) {
                console.log('No countries to highlight');
                return;
            }
            
            // Normalize countries - remove duplicates and trim
            const normalizedCountries = [...new Set(countries.map(c => c.trim()))];
            console.log('highlightCountries called with:', normalizedCountries);
            
            // Small delay to ensure previous highlight is cleared
            setTimeout(() => {
                // If style is already loaded, add layer immediately
                if (map.isStyleLoaded()) {
                    addCountryHighlightLayer(normalizedCountries);
                } else {
                    // Wait for map to be ready
                    map.once('style.load', () => {
                        addCountryHighlightLayer(normalizedCountries);
                    });
                }
            }, 50);
        }
        
        // Function to add country highlight layer using GeoJSON source
        function addCountryHighlightLayer(countries) {
            try {
                console.log('Adding country highlight layer for countries:', countries);
                
                // Ensure we clear everything first
                clearCountryHighlight();
                
                // Double-check removal
                if (map.getLayer('country-highlight-border')) {
                    try { map.removeLayer('country-highlight-border'); } catch(e) {}
                }
                if (map.getLayer('country-highlight')) {
                    try { map.removeLayer('country-highlight'); } catch(e) {}
                }
                if (map.getSource('country-highlight')) {
                    try { map.removeSource('country-highlight'); } catch(e) {}
                }
                
                // Try multiple GeoJSON sources for countries
                const countryGeoJsonSources = [
                    'https://raw.githubusercontent.com/holtzy/D3-graph-gallery/master/DATA/world.geojson',
                    'https://raw.githubusercontent.com/datasets/geo-boundaries-world-110m/master/countries.geojson'
                ];
                
                let sourceIndex = 0;
                
                const tryNextSource = () => {
                    if (sourceIndex >= countryGeoJsonSources.length) {
                        console.warn('All country GeoJSON sources failed, trying Mapbox boundaries fallback');
                        tryMapboxCountryBoundaries(countries);
                        return;
                    }
                    
                    const countryGeoJsonUrl = countryGeoJsonSources[sourceIndex];
                    console.log(`Trying country GeoJSON source ${sourceIndex + 1}: ${countryGeoJsonUrl}`);
                    
                    fetch(countryGeoJsonUrl)
                        .then(response => {
                            if (!response.ok) {
                                throw new Error(`HTTP ${response.status}`);
                            }
                            return response.json();
                        })
                        .then(data => {
                            // Normalize country names for matching
                            const countryNames = countries.map(c => c.trim());
                            const countryNameVariants = {};
                            countries.forEach(country => {
                                const normalized = country.trim();
                                countryNameVariants[normalized] = [
                                    normalized,
                                    normalized.toLowerCase(),
                                    normalized.toUpperCase()
                                ];
                                
                                // Add common variants
                                if (normalized === 'Mexico') {
                                    countryNameVariants[normalized].push('México', 'mexico', 'MEXICO', 'MEX');
                                }
                                if (normalized === 'United States') {
                                    countryNameVariants[normalized].push('USA', 'US', 'United States of America');
                                }
                            });
                            
                            console.log('Looking for countries:', countryNames);
                            console.log('Total features in GeoJSON:', data.features.length);
                            
                            // Log first feature to see structure
                            if (data.features.length > 0) {
                                console.log('Sample country feature properties:', data.features[0].properties);
                            }
                            
                            let filteredFeatures = [];
                            let matchedPattern = null;
                            
                            // Try different property name patterns for countries
                            const propertyPatterns = [
                                { name: 'NAME', code: 'ISO_A2' },
                                { name: 'name', code: 'iso_a2' },
                                { name: 'NAME_EN', code: 'ISO_A2' },
                                { name: 'NAME_LONG', code: 'ISO_A2' },
                                { name: 'ADMIN', code: 'ISO_A2' },
                                { name: 'NAME', code: 'ISO' },
                                { name: 'name', code: 'iso' }
                            ];
                            
                            for (const pattern of propertyPatterns) {
                                filteredFeatures = data.features.filter(feature => {
                                    const props = feature.properties || {};
                                    const countryName = (props[pattern.name] || '').toString().trim();
                                    const countryCode = (props[pattern.code] || '').toString().trim();
                                    
                                    // Check if any country name variant matches
                                    for (const country of countryNames) {
                                        const variants = countryNameVariants[country] || [country];
                                        
                                        // Exact match by name
                                        if (countryName && variants.some(v => 
                                            countryName.toLowerCase() === v.toLowerCase() ||
                                            countryName.toLowerCase().includes(v.toLowerCase()) ||
                                            v.toLowerCase().includes(countryName.toLowerCase())
                                        )) {
                                            return true;
                                        }
                                        
                                        // Match by code (e.g., 'MX' for Mexico)
                                        if (countryCode) {
                                            if (country === 'Mexico' && (countryCode === 'MX' || countryCode === 'MEX')) {
                                                return true;
                                            }
                                            if (country === 'United States' && (countryCode === 'US' || countryCode === 'USA')) {
                                                return true;
                                            }
                                        }
                                    }
                                    
                                    return false;
                                });
                                
                                if (filteredFeatures.length > 0) {
                                    matchedPattern = pattern;
                                    console.log(`Found ${filteredFeatures.length} countries using pattern:`, pattern);
                                    console.log('Matched countries:', filteredFeatures.map(f => {
                                        const props = f.properties || {};
                                        return props[pattern.name] || props[pattern.code] || 'unknown';
                                    }));
                                    break;
                                }
                            }
                            
                            console.log(`Found ${filteredFeatures.length} countries to highlight out of ${countries.length} requested`);
                            
                            if (filteredFeatures.length === 0) {
                                console.warn('No matching countries found, trying next source...');
                                sourceIndex++;
                                tryNextSource();
                                return;
                            }
                            
                            // Create filtered GeoJSON with ONLY the matched features
                            const filteredGeoJson = {
                                type: 'FeatureCollection',
                                features: filteredFeatures
                            };
                            
                            // Always create a new source to avoid stale data
                            if (map.getSource('country-highlight')) {
                                try {
                                    map.removeSource('country-highlight');
                                } catch(e) {
                                    console.warn('Error removing old country source:', e);
                                }
                            }
                            
                            // Add fresh source with filtered GeoJSON
                            map.addSource('country-highlight', {
                                type: 'geojson',
                                data: filteredGeoJson
                            });
                            
                            console.log('Created country source with', filteredGeoJson.features.length, 'features');
                            
                            // Find a good layer to insert before
                            const layers = map.getStyle().layers || [];
                            const labelLayer = layers.find(l => 
                                l.type === 'symbol' && 
                                (l.id.includes('label') || l.id.includes('place'))
                            )?.id;
                            
                            const insertBefore = labelLayer || undefined;
                            
                            // Remove existing layers if they exist
                            if (map.getLayer('country-highlight')) {
                                map.removeLayer('country-highlight');
                            }
                            if (map.getLayer('country-highlight-border')) {
                                map.removeLayer('country-highlight-border');
                            }
                            
                            // Add fill layer
                            map.addLayer({
                                id: 'country-highlight',
                                type: 'fill',
                                source: 'country-highlight',
                                paint: {
                                    'fill-color': accentColor,
                                    'fill-opacity': 0.3
                                }
                            }, insertBefore);
                            
                            // Add border layer
                            map.addLayer({
                                id: 'country-highlight-border',
                                type: 'line',
                                source: 'country-highlight',
                                paint: {
                                    'line-color': accentColor,
                                    'line-width': 3,
                                    'line-opacity': 1
                                }
                            }, insertBefore);
                            
                            console.log('Country highlight layers added successfully');
                        })
                        .catch(error => {
                            console.warn(`Error with country source ${sourceIndex + 1}:`, error);
                            sourceIndex++;
                            tryNextSource();
                        });
                };
                
                // Start trying sources
                tryNextSource();
                
            } catch (e) {
                console.error('Could not add country highlight layer:', e);
            }
        }
        
        // Fallback function to try Mapbox country boundaries
        function tryMapboxCountryBoundaries(countries) {
            try {
                const sourceId = 'boundaries-adm0';
                const sourceLayer = 'boundaries_admin_0';
                
                // Try to add boundaries source
                if (!map.getSource(sourceId)) {
                    map.addSource(sourceId, {
                        type: 'vector',
                        url: 'mapbox://mapbox.boundaries-adm0-v3'
                    });
                }
                
                // Build filter for countries
                const countryCodes = countries.map(country => {
                    if (country === 'Mexico') return 'MX';
                    if (country === 'United States') return 'US';
                    return country;
                });
                
                const countryFilters = countryCodes.map(code => ['==', ['get', 'iso_3166_1_alpha_2'], code]);
                const filter = countryFilters.length === 1 ? countryFilters[0] : ['any', ...countryFilters];
                
                // Wait for source and add layers
                const tryAdd = () => {
                    const source = map.getSource(sourceId);
                    if (source && source.loaded) {
                        // Add layers similar to state highlighting
                        const layers = map.getStyle().layers || [];
                        const labelLayer = layers.find(l => 
                            l.type === 'symbol' && 
                            (l.id.includes('label') || l.id.includes('place'))
                        )?.id;
                        
                        const insertBefore = labelLayer || undefined;
                        
                        map.addLayer({
                            id: 'country-highlight',
                            type: 'fill',
                            source: sourceId,
                            'source-layer': sourceLayer,
                            filter: filter,
                            paint: {
                                'fill-color': accentColor,
                                'fill-opacity': 0.3
                            }
                        }, insertBefore);
                        
                        map.addLayer({
                            id: 'country-highlight-border',
                            type: 'line',
                            source: sourceId,
                            'source-layer': sourceLayer,
                            filter: filter,
                            paint: {
                                'line-color': accentColor,
                                'line-width': 3,
                                'line-opacity': 1
                            }
                        }, insertBefore);
                        return true;
                    }
                    return false;
                };
                
                if (!tryAdd()) {
                    map.once('sourcedata', (e) => {
                        if (e.sourceId === sourceId && e.isSourceLoaded) {
                            tryAdd();
                        }
                    });
                }
            } catch (e) {
                console.error('Mapbox country boundaries fallback failed:', e);
            }
        }
        
        // Function to clear country highlight
        function clearCountryHighlight() {
            try {
                if (map.getLayer('country-highlight-border')) {
                    map.removeLayer('country-highlight-border');
                }
                if (map.getLayer('country-highlight')) {
                    map.removeLayer('country-highlight');
                }
                // Note: We keep the source in case we need it again
            } catch (e) {
                // Ignore errors if layers don't exist
            }
        }
        
        // Function to highlight states on the map
        function highlightStates(states) {
            // Clear any existing highlight FIRST
            clearStateHighlight();
            
            if (!states || states.length === 0) {
                console.log('No states to highlight');
                return;
            }
            
            // Normalize states - remove duplicates and trim
            const normalizedStates = [...new Set(states.map(s => s.toUpperCase().trim()))];
            console.log('highlightStates called with:', normalizedStates);
            
            // Small delay to ensure previous highlight is cleared
            setTimeout(() => {
                // If style is already loaded, add layer immediately
                if (map.isStyleLoaded()) {
                    addStateHighlightLayer(normalizedStates);
                } else {
                    // Wait for map to be ready
                    map.once('style.load', () => {
                        addStateHighlightLayer(normalizedStates);
                    });
                }
            }, 50);
        }
        
        // Function to add the highlight layer using GeoJSON source
        function addStateHighlightLayer(states) {
            try {
                console.log('Adding state highlight layer for states:', states);
                
                // Ensure we clear everything first
                clearStateHighlight();
                
                // Double-check removal
                if (map.getLayer('state-highlight-border')) {
                    try { map.removeLayer('state-highlight-border'); } catch(e) {}
                }
                if (map.getLayer('state-highlight')) {
                    try { map.removeLayer('state-highlight'); } catch(e) {}
                }
                if (map.getSource('state-highlight')) {
                    try { map.removeSource('state-highlight'); } catch(e) {}
                }
                
                // Try multiple GeoJSON sources in order of preference
                const geoJsonSources = [
                    'https://raw.githubusercontent.com/PublicaMundi/MappingAPI/master/data/geojson/us-states.json',
                    'https://raw.githubusercontent.com/plotly/datasets/master/geojson-counties-fips.json'
                ];
                
                let sourceIndex = 0;
                
                const tryNextSource = () => {
                    if (sourceIndex >= geoJsonSources.length) {
                        console.warn('All GeoJSON sources failed, trying Mapbox boundaries fallback');
                        tryMapboxBoundaries(states);
                        return;
                    }
                    
                    const statesGeoJsonUrl = geoJsonSources[sourceIndex];
                    console.log(`Trying GeoJSON source ${sourceIndex + 1}: ${statesGeoJsonUrl}`);
                    
                    fetch(statesGeoJsonUrl)
                        .then(response => {
                            if (!response.ok) {
                                throw new Error(`HTTP ${response.status}`);
                            }
                            return response.json();
                        })
                        .then(data => {
                            // Filter to only include the states we want to highlight
                            const stateCodes = states.map(s => s.toUpperCase().trim());
                            const stateNames = states.map(s => {
                                const code = s.toUpperCase().trim();
                                return US_STATE_MAP[code] || '';
                            }).filter(n => n);
                            
                            console.log('Looking for states:', { stateCodes, stateNames });
                            console.log('Total features in GeoJSON:', data.features.length);
                            
                            // Log first feature to see structure
                            if (data.features.length > 0) {
                                console.log('Sample feature properties:', data.features[0].properties);
                            }
                            
                            let filteredFeatures = [];
                            let matchedPattern = null;
                            
                            // Try different property name patterns
                            const propertyPatterns = [
                                { code: 'STATE_ABBR', name: 'NAME' },
                                { code: 'STUSPS', name: 'NAME' },
                                { code: 'STATE', name: 'STATE_NAME' },
                                { code: 'code', name: 'name' },
                                { code: 'abbr', name: 'name' },
                                { code: 'id', name: 'name' },
                                { code: 'ST', name: 'NAME' }
                            ];
                            
                            for (const pattern of propertyPatterns) {
                                filteredFeatures = data.features.filter(feature => {
                                    const props = feature.properties || {};
                                    const stateCode = (props[pattern.code] || '').toString().toUpperCase().trim();
                                    const stateName = (props[pattern.name] || '').toString().toUpperCase().trim();
                                    
                                    // Exact match by code (preferred)
                                    if (stateCode && stateCodes.includes(stateCode)) {
                                        return true;
                                    }
                                    
                                    // Exact match by name (fallback)
                                    if (stateName && stateNames.length > 0) {
                                        return stateNames.some(name => {
                                            const nameUpper = name.toUpperCase().trim();
                                            // Only exact match, no partial matching
                                            return stateName === nameUpper;
                                        });
                                    }
                                    
                                    return false;
                                });
                                
                                if (filteredFeatures.length > 0) {
                                    matchedPattern = pattern;
                                    console.log(`Found ${filteredFeatures.length} states using pattern:`, pattern);
                                    console.log('Matched states:', filteredFeatures.map(f => {
                                        const props = f.properties || {};
                                        return props[pattern.code] || props[pattern.name] || 'unknown';
                                    }));
                                    break;
                                }
                            }
                            
                            console.log(`Found ${filteredFeatures.length} states to highlight out of ${states.length} requested`);
                            
                            // Verify we're not highlighting too many states
                            if (filteredFeatures.length > states.length * 2) {
                                console.warn(`Warning: Found ${filteredFeatures.length} features but only requested ${states.length} states. This might indicate a filtering issue.`);
                            }
                            
                            if (filteredFeatures.length === 0) {
                                console.warn('No matching states found, trying next source...');
                                sourceIndex++;
                                tryNextSource();
                                return;
                            }
                            
                            // Verify we have the right number of features
                            if (filteredFeatures.length !== states.length) {
                                console.warn(`Mismatch: Expected ${states.length} states but found ${filteredFeatures.length} features. This might indicate a filtering issue.`);
                                // Log what we actually matched
                                const matchedCodes = filteredFeatures.map(f => {
                                    const props = f.properties || {};
                                    return Object.values(props).find(v => 
                                        stateCodes.includes(String(v).toUpperCase().trim())
                                    ) || 'unknown';
                                });
                                console.log('Matched codes:', matchedCodes);
                                console.log('Expected codes:', stateCodes);
                            }
                            
                            // Create filtered GeoJSON with ONLY the matched features
                            const filteredGeoJson = {
                                type: 'FeatureCollection',
                                features: filteredFeatures
                            };
                            
                            // Always create a new source to avoid stale data
                            if (map.getSource('state-highlight')) {
                                try {
                                    map.removeSource('state-highlight');
                                } catch(e) {
                                    console.warn('Error removing old source:', e);
                                }
                            }
                            
                            // Add fresh source with filtered GeoJSON
                            map.addSource('state-highlight', {
                                type: 'geojson',
                                data: filteredGeoJson
                            });
                            
                            console.log('Created source with', filteredGeoJson.features.length, 'features');
                            
                            // Find a good layer to insert before
                            const layers = map.getStyle().layers || [];
                            const labelLayer = layers.find(l => 
                                l.type === 'symbol' && 
                                (l.id.includes('label') || l.id.includes('place'))
                            )?.id;
                            
                            const insertBefore = labelLayer || undefined;
                            
                            // Remove existing layers if they exist
                            if (map.getLayer('state-highlight')) {
                                map.removeLayer('state-highlight');
                            }
                            if (map.getLayer('state-highlight-border')) {
                                map.removeLayer('state-highlight-border');
                            }
                            
                            // Add fill layer
                            map.addLayer({
                                id: 'state-highlight',
                                type: 'fill',
                                source: 'state-highlight',
                                paint: {
                                    'fill-color': accentColor,
                                    'fill-opacity': 0.3
                                }
                            }, insertBefore);
                            
                            // Add border layer
                            map.addLayer({
                                id: 'state-highlight-border',
                                type: 'line',
                                source: 'state-highlight',
                                paint: {
                                    'line-color': accentColor,
                                    'line-width': 3,
                                    'line-opacity': 1
                                }
                            }, insertBefore);
                            
                            console.log('State highlight layers added successfully');
                        })
                        .catch(error => {
                            console.warn(`Error with source ${sourceIndex + 1}:`, error);
                            sourceIndex++;
                            tryNextSource();
                        });
                };
                
                // Start trying sources
                tryNextSource();
                    
            } catch (e) {
                console.error('Could not add state highlight layer:', e);
            }
        }
        
        // Fallback function to try Mapbox boundaries
        function tryMapboxBoundaries(states) {
            try {
                const sourceId = 'boundaries-adm1';
                const sourceLayer = 'boundaries_admin_1';
                
                // Try to add boundaries source
                if (!map.getSource(sourceId)) {
                    map.addSource(sourceId, {
                        type: 'vector',
                        url: 'mapbox://mapbox.boundaries-adm1-v3'
                    });
                }
                
                // Build filter
                const stateCodes = states.map(state => `US-${state.toUpperCase()}`);
                const stateFilters = stateCodes.map(code => ['==', ['get', 'iso_3166_1'], code]);
                const filter = stateFilters.length === 1 ? stateFilters[0] : ['any', ...stateFilters];
                
                // Wait for source and add layers
                const tryAdd = () => {
                    const source = map.getSource(sourceId);
                    if (source && source.loaded) {
                        addHighlightLayers(sourceId, sourceLayer, filter);
                        return true;
                    }
                    return false;
                };
                
                if (!tryAdd()) {
                    map.once('sourcedata', (e) => {
                        if (e.sourceId === sourceId && e.isSourceLoaded) {
                            tryAdd();
                        }
                    });
                }
            } catch (e) {
                console.error('Mapbox boundaries fallback failed:', e);
            }
        }
        
        // Helper function to add the actual highlight layers
        function addHighlightLayers(sourceId, sourceLayer, filter) {
            try {
                console.log('Adding highlight layers with:', { sourceId, sourceLayer, filter });
                
                // Find a good layer to insert before (labels or water)
                const layers = map.getStyle().layers || [];
                const labelLayer = layers.find(l => 
                    l.type === 'symbol' && 
                    (l.id.includes('label') || l.id.includes('place'))
                )?.id;
                
                const insertBefore = labelLayer || undefined;
                console.log('Inserting before layer:', insertBefore);
                
                // Add highlight fill layer
                map.addLayer({
                    id: 'state-highlight',
                    type: 'fill',
                    source: sourceId,
                    'source-layer': sourceLayer,
                    filter: filter,
                    paint: {
                        'fill-color': accentColor,
                        'fill-opacity': 0.3
                    }
                }, insertBefore);
                console.log('Added fill layer');
                
                // Add border layer for better visibility
                map.addLayer({
                    id: 'state-highlight-border',
                    type: 'line',
                    source: sourceId,
                    'source-layer': sourceLayer,
                    filter: filter,
                    paint: {
                        'line-color': accentColor,
                        'line-width': 3,
                        'line-opacity': 1
                    }
                }, insertBefore);
                console.log('Added border layer');
            } catch (e) {
                console.error('Could not add highlight layers:', e);
            }
        }
        
        // Function to clear state highlight
        function clearStateHighlight() {
            try {
                if (map.getLayer('state-highlight-border')) {
                    map.removeLayer('state-highlight-border');
                }
                if (map.getLayer('state-highlight')) {
                    map.removeLayer('state-highlight');
                }
                // Note: We keep the source in case we need it again
            } catch (e) {
                // Ignore errors if layers don't exist
            }
        }
        
        // Function to clear all highlights (both states and countries)
        function clearAllHighlights() {
            clearStateHighlight();
            clearCountryHighlight();
        }
        
        function zoomToSalesManager(manager) {
            let coords = [];
            
            // Get state coordinates
            if (manager.states && manager.states.length > 0) {
                const stateCoords = manager.states
                    .map(state => getStateCenterCoords(state))
                    .filter(coord => coord !== null);
                coords = coords.concat(stateCoords);
                
                // Highlight states
                console.log('Highlighting states for manager:', manager.name, manager.states);
                highlightStates(manager.states);
            }
            
            // Get country coordinates
            if (manager.countries && manager.countries.length > 0) {
                const countryCoords = manager.countries
                    .map(country => getCountryCenterCoords(country))
                    .filter(coord => coord !== null);
                coords = coords.concat(countryCoords);
                
                // Highlight countries
                console.log('Highlighting countries for manager:', manager.name, manager.countries);
                highlightCountries(manager.countries);
            }
            
            // If no states or countries, this is "Global" coverage - highlight all countries
            if ((!manager.states || manager.states.length === 0) && 
                (!manager.countries || manager.countries.length === 0)) {
                console.log('Global coverage detected - highlighting all countries');
                
                // Highlight all countries in the world
                highlightAllCountries();
                
                // Set coordinates for zoom to show the world
                const worldCenter = [0, 20]; // Center of world map
                coords = [worldCenter];
            }
            
            if (coords.length === 0) {
                clearAllHighlights();
                return;
            }
            
            // Calculate bounds
            const lngs = coords.map(c => c[0]);
            const lats = coords.map(c => c[1]);
            const minLng = Math.min(...lngs);
            const maxLng = Math.max(...lngs);
            const minLat = Math.min(...lats);
            const maxLat = Math.max(...lats);
            
            // Fly to bounds
            try {
                map.stop();
            } catch(_) {}
            
            // Determine if this is global coverage (no specific states/countries)
            const isGlobal = (!manager.states || manager.states.length === 0) && 
                            (!manager.countries || manager.countries.length === 0);
            
            map.fitBounds(
                [[minLng, minLat], [maxLng, maxLat]],
                {
                    padding: {top: 50, bottom: 50, left: 400, right: 50},
                    duration: 2000,
                    maxZoom: isGlobal ? 2 : (manager.countries ? 4 : 6) // Very low zoom for global, lower for countries
                }
            );
        }
        
        // Calculate center point of a manager's coverage area
        function getManagerCenterCoords(manager) {
            let coords = [];
            
            // Get state coordinates
            if (manager.states && manager.states.length > 0) {
                const stateCoords = manager.states
                    .map(state => getStateCenterCoords(state))
                    .filter(coord => coord !== null);
                coords = coords.concat(stateCoords);
            }
            
            // Get country coordinates
            if (manager.countries && manager.countries.length > 0) {
                const countryCoords = manager.countries
                    .map(country => getCountryCenterCoords(country))
                    .filter(coord => coord !== null);
                coords = coords.concat(countryCoords);
            }
            
            if (coords.length === 0) return null;
            
            // Calculate average (center point)
            const avgLng = coords.reduce((sum, c) => sum + c[0], 0) / coords.length;
            const avgLat = coords.reduce((sum, c) => sum + c[1], 0) / coords.length;
            
            return [avgLng, avgLat];
        }
        
        // Function to expand search query with state abbreviations if full state name is searched
        function expandSearchQuery(query) {
            if (!query) return [query];
            const queryLower = query.toLowerCase().trim();
            const expandedTerms = [queryLower];
            
            // Check if query is US/USA/United States - if so, add all US state abbreviations
            const usVariants = ['us', 'usa', 'united states', 'united states of america'];
            const isUSSearch = usVariants.some(variant => queryLower === variant || queryLower.includes(variant));
            
            if (isUSSearch) {
                // Add all US state abbreviations
                Object.keys(US_STATE_MAP).forEach(abbrev => {
                    const abbrevLower = abbrev.toLowerCase();
                    if (!expandedTerms.includes(abbrevLower)) {
                        expandedTerms.push(abbrevLower);
                    }
                });
                // Also add "united states" and "usa" to search terms
                if (!expandedTerms.includes('united states')) {
                    expandedTerms.push('united states');
                }
                if (!expandedTerms.includes('usa')) {
                    expandedTerms.push('usa');
                }
            }
            
            // Check if query matches any full state name (partial or full)
            Object.entries(US_STATE_MAP).forEach(([abbrev, fullName]) => {
                const fullNameLower = fullName.toLowerCase();
                const abbrevLower = abbrev.toLowerCase();
                
                // If query contains full state name or vice versa, add abbreviation
                if (queryLower.includes(fullNameLower) || fullNameLower.includes(queryLower)) {
                    if (!expandedTerms.includes(abbrevLower)) {
                        expandedTerms.push(abbrevLower);
                    }
                    if (!expandedTerms.includes(fullNameLower)) {
                        expandedTerms.push(fullNameLower);
                    }
                }
                
                // If query is exactly an abbreviation, add full name
                if (queryLower === abbrevLower) {
                    if (!expandedTerms.includes(fullNameLower)) {
                        expandedTerms.push(fullNameLower);
                    }
                }
            });
            
            return expandedTerms;
        }
        
        function buildList() {
            const q = (searchEl?.value || '').toLowerCase();
            const buSel = (buFilterEl?.value || 'all');
            const center = map.getCenter();
            
            // Expand search query to include state abbreviations/names
            const searchTerms = expandSearchQuery(q);
            
            // Filter locations
            let pool = feats.slice();
            if (buFilterEl && buSel && buSel !== 'all') {
                pool = pool.filter(f => {
                    const p = f.properties;
                    const bu = (p.buEffective || p.bu || '').toLowerCase();
                    return bu === buSel.toLowerCase();
                });
            }
            if (q) {
                pool = pool.filter(f => {
                    const searchableText = JSON.stringify(f.properties).toLowerCase();
                    // Check if any search term matches
                    return searchTerms.some(term => searchableText.includes(term));
                });
            }
            
            // Filter sales managers based on search
            let matchingManagers = hardcodedSalesManagers;
            if (q) {
                matchingManagers = hardcodedSalesManagers.filter(manager => {
                    // Check if this is a global rep (no states, no countries)
                    const isGlobal = (!manager.states || manager.states.length === 0) && 
                                     (!manager.countries || manager.countries.length === 0);
                    
                    // Global reps always show in search results
                    if (isGlobal) {
                        return true;
                    }
                    
                    // For non-global reps, check if search matches
                    const searchText = [
                        manager.name || '',
                        manager.title || '',
                        manager.email || '',
                        manager.phone || '',
                        (manager.states || []).join(' '),
                        (manager.countries || []).join(' '),
                        (manager.regions || []).join(' ')
                    ].join(' ').toLowerCase();
                    // Check if any search term matches
                    return searchTerms.some(term => searchText.includes(term));
                });
            }
            
            // Create combined array with distance calculations
            const combinedItems = [];
            
            // Add locations with their coordinates (only if filter allows)
            if (currentFilter === 'locations') {
                pool.forEach(f => {
                    const coords = f.geometry.coordinates;
                    const distance = haversineKm(center.lng, center.lat, coords[0], coords[1]);
                    combinedItems.push({
                        type: 'location',
                        data: f,
                        distance: distance
                    });
                });
            }
            
            // Add managers with their coverage area center (only if filter allows)
            if (currentFilter === 'global-reps' || currentFilter === 'outside-reps') {
                // Filter managers based on whether they're global or outside
                const filteredManagers = matchingManagers.filter(manager => {
                    const isGlobal = (!manager.states || manager.states.length === 0) && 
                                     (!manager.countries || manager.countries.length === 0);
                    
                    if (currentFilter === 'global-reps') {
                        return isGlobal; // Only global reps
                    } else if (currentFilter === 'outside-reps') {
                        return !isGlobal; // Only outside reps (have states/countries)
                    }
                    return false;
                });
                
                filteredManagers.forEach(manager => {
                    const managerCenter = getManagerCenterCoords(manager);
                    let distance = Infinity; // Default to end of list if no coverage
                    if (managerCenter) {
                        distance = haversineKm(center.lng, center.lat, managerCenter[0], managerCenter[1]);
                    }
                    combinedItems.push({
                        type: 'manager',
                        data: manager,
                        distance: distance
                    });
                });
            }
            
            // Sort everything by distance
            combinedItems.sort((a, b) => a.distance - b.distance);
            
            // Build HTML for sorted items
            const htmlItems = combinedItems.map(item => {
                if (item.type === 'location') {
                    return listItemHTML(item.data);
                } else {
                    // Build manager HTML - formatted like locations with circular photo
                    const manager = item.data;
                    const name = manager.name || '';
                    const photo = manager.photo ? `<img src="${manager.photo}" alt="${name}" style="width: 50px; height: 50px; border-radius: 5000%; object-fit: cover; border: 2px solid var(--accent); float: left; margin-right: 12px; margin-bottom: 8px;">` : '';
                    const titleBadge = manager.title ? `<span class="badge">${manager.title}</span>` : '';
                    
                    // Build coverage display
                    let coverageParts = [];
                    if (manager.states && manager.states.length > 0) {
                        coverageParts.push(manager.states.join(', '));
                    }
                    if (manager.countries && manager.countries.length > 0) {
                        coverageParts.push(manager.countries.join(', '));
                    }
                    if (manager.regions && manager.regions.length > 0) {
                        coverageParts.push(manager.regions.join(', '));
                    }
                    // Show "Global" if no coverage defined
                    const coverageDisplay = coverageParts.length > 0 
                        ? coverageParts.join(' • ')
                        : 'Global';
                    const coverageLine = `<span class="sb-line"><span style="color:var(--accent)!important;font-weight:800!important">Coverage:</span> ${coverageDisplay}</span>`;
                    
                    const emailLine = manager.email ? `<span class="sb-line"><span style="color:var(--accent)!important;font-weight:800!important">Email:</span> <a class="sb-link" href="mailto:${manager.email}">${manager.email}</a></span>` : '';
                    const phoneLine = manager.phone ? `<span class="sb-line"><span style="color:var(--accent)!important;font-weight:800!important">Phone:</span> <a class="sb-link" href="${telHref(manager.phone)}">${manager.phone}</a></span>` : '';
                    
                    return `<li class="sb-item sales-manager-item" data-manager-name="${name}">
                        ${photo}
                        <h4 class="sb-title" style="display:block!important;font-size:18px!important;color:#fff!important;font-weight:800!important;padding:0 8px!important;">${name}</h4>
                        <p class="sb-meta">
                            ${titleBadge}
                            ${coverageLine}
                            ${phoneLine}
                            ${emailLine}
                        </p>
                    </li>`;
                }
            }).join('');
            
            // Render combined list
            if (listEl) {
                listEl.innerHTML = htmlItems;
                
                // Update visible count
                if (cv) cv.textContent = combinedItems.length;
                
                // Update total count based on current filter
                if (ct) {
                    let totalCount = 0;
                    if (currentFilter === 'locations') {
                        totalCount = feats.length;
                    } else if (currentFilter === 'global-reps') {
                        totalCount = hardcodedSalesManagers.filter(m => 
                            (!m.states || m.states.length === 0) && 
                            (!m.countries || m.countries.length === 0)
                        ).length;
                    } else if (currentFilter === 'outside-reps') {
                        totalCount = hardcodedSalesManagers.filter(m => 
                            (m.states && m.states.length > 0) || 
                            (m.countries && m.countries.length > 0)
                        ).length;
                    }
                    ct.textContent = totalCount;
                }
                
                // Add click handlers for locations
                listEl.querySelectorAll('.sb-item:not(.sales-manager-item)').forEach(li => {
                    li.addEventListener('click', e => {
                        e.preventDefault();
                        e.stopPropagation();
                        const id = +li.dataset.id;
                        if (!id) return;
                        const f = feats.find(x => x.properties._id === id);
                        if (!f) return;
                        // Clear all highlights when clicking a location
                        clearAllHighlights();
                        if (selectedId && selectedId !== id) {
                            try {
                                map.stop();
                            } catch(_) {}
                            map.flyTo({
                                center: f.geometry.coordinates,
                                zoom: Math.max(map.getZoom(), 8.8),
                                duration: 1200,
                                easing: t => 1 - Math.pow(1-t, 3),
                                essential: true
                            });
                            map.once('moveend', () => {
                                goTo(id);
                            });
                        } else {
                            goTo(id);
                        }
                    }, {passive: false});
                });
                
                // Add click handlers for sales managers
                listEl.querySelectorAll('.sales-manager-item').forEach(li => {
                    li.addEventListener('click', e => {
                        // Don't trigger if clicking on a link
                        if (e.target.tagName === 'A') return;
                        
                        e.preventDefault();
                        e.stopPropagation();
                        const managerName = li.dataset.managerName;
                        const manager = hardcodedSalesManagers.find(m => m.name === managerName);
                        if (manager) {
                            zoomToSalesManager(manager);
                        }
                    }, {passive: false});
                });
            }
        }
        
        if (searchEl) searchEl.addEventListener('input', buildList);
        if (buFilterEl) {
            buFilterEl.addEventListener('change', () => {
                applyMapFilter();
                buildList();
            });
        }
        
        // Tab filter event listeners
        const tabButtons = document.querySelectorAll('.sb-tab');
        
        // Initialize active tab with !important styles
        const initialActiveTab = document.querySelector('.sb-tab.active');
        if (initialActiveTab) {
            initialActiveTab.style.setProperty('color', '#fff', 'important');
            initialActiveTab.style.setProperty('background', 'var(--accent)', 'important');
            initialActiveTab.style.setProperty('box-shadow', '0 2px 4px rgba(0,0,0,0.2)', 'important');
            initialActiveTab.style.setProperty('display', 'flex', 'important');
            initialActiveTab.style.setProperty('align-items', 'center', 'important');
            initialActiveTab.style.setProperty('justify-content', 'center', 'important');
            initialActiveTab.style.setProperty('text-align', 'center', 'important');
            initialActiveTab.style.setProperty('padding', '12px 16px', 'important');
            initialActiveTab.style.setProperty('min-height', '40px', 'important');
            initialActiveTab.style.setProperty('line-height', '1.2', 'important');
            initialActiveTab.style.setProperty('text-transform', 'none', 'important');
            initialActiveTab.style.setProperty('margin', '0', 'important');
            initialActiveTab.style.setProperty('margin-bottom', '0', 'important');
            initialActiveTab.style.setProperty('margin-top', '0', 'important');
        }
        
        // Initialize inactive tabs
        tabButtons.forEach(t => {
            if (!t.classList.contains('active')) {
                t.style.setProperty('color', 'rgba(255,255,255,0.6)', 'important');
                t.style.setProperty('background', 'transparent', 'important');
                t.style.setProperty('box-shadow', 'none', 'important');
                t.style.setProperty('display', 'flex', 'important');
                t.style.setProperty('align-items', 'center', 'important');
                t.style.setProperty('justify-content', 'center', 'important');
                t.style.setProperty('text-align', 'center', 'important');
                t.style.setProperty('padding', '12px 16px', 'important');
                t.style.setProperty('min-height', '40px', 'important');
                t.style.setProperty('line-height', '1.2', 'important');
                t.style.setProperty('text-transform', 'none', 'important');
                t.style.setProperty('margin', '0', 'important');
                t.style.setProperty('margin-bottom', '0', 'important');
                t.style.setProperty('margin-top', '0', 'important');
            }
        });
        
        tabButtons.forEach(tab => {
            tab.addEventListener('click', e => {
                e.preventDefault();
                const filter = tab.dataset.filter;
                
                // Update active state with !important inline styles
                tabButtons.forEach(t => {
                    t.classList.remove('active');
                    // Use setProperty with important flag for all styles
                    t.style.setProperty('color', 'rgba(255,255,255,0.6)', 'important');
                    t.style.setProperty('background', 'transparent', 'important');
                    t.style.setProperty('box-shadow', 'none', 'important');
                    t.style.setProperty('display', 'flex', 'important');
                    t.style.setProperty('align-items', 'center', 'important');
                    t.style.setProperty('justify-content', 'center', 'important');
                    t.style.setProperty('text-align', 'center', 'important');
                    t.style.setProperty('padding', '12px 16px', 'important');
                    t.style.setProperty('min-height', '40px', 'important');
                    t.style.setProperty('line-height', '1.2', 'important');
                    t.style.setProperty('text-transform', 'none', 'important');
                    t.style.setProperty('margin', '0', 'important');
                    t.style.setProperty('margin-bottom', '0', 'important');
                    t.style.setProperty('margin-top', '0', 'important');
                });
                tab.classList.add('active');
                // Use setProperty with important flag for active tab
                tab.style.setProperty('color', '#fff', 'important');
                tab.style.setProperty('background', 'var(--accent)', 'important');
                tab.style.setProperty('box-shadow', '0 2px 4px rgba(0,0,0,0.2)', 'important');
                tab.style.setProperty('display', 'flex', 'important');
                tab.style.setProperty('align-items', 'center', 'important');
                tab.style.setProperty('justify-content', 'center', 'important');
                tab.style.setProperty('text-align', 'center', 'important');
                tab.style.setProperty('padding', '12px 16px', 'important');
                tab.style.setProperty('min-height', '40px', 'important');
                tab.style.setProperty('line-height', '1.2', 'important');
                tab.style.setProperty('text-transform', 'none', 'important');
                tab.style.setProperty('margin', '0', 'important');
                tab.style.setProperty('margin-bottom', '0', 'important');
                tab.style.setProperty('margin-top', '0', 'important');
                
                // Update filter state
                currentFilter = filter;
                
                // Clear all highlights when switching between any tabs
                clearAllHighlights();
                
                // Update marker visibility based on mode
                updateMarkerVisibility();
                
                // Rebuild list
                buildList();
            });
        });
        
        map.on('moveend', buildList);
        map.on('zoomend', buildList);
        
        // Weather preload
        function updateStatusAndRefresh(f, cw, tz) {
            const p = f.properties;
            p.status = composeStatus(p.lat, p.lon, tz, cw?.weathercode, cw?.temperature);
            WX_CACHE.set(wxKey(p.lat, p.lon), {status: p.status});
            const holder = document.getElementById(`status-${p._id}`);
            if (holder) {
                holder.textContent = p.status;
                holder.classList.add('pop-in');
            }
            if (activePopup && selectedId === p._id) {
                try {
                    const el = activePopup.getElement?.();
                    const statusEl = el?.querySelector('.popup-bottom .status');
                    if (statusEl) {
                        statusEl.textContent = p.status;
                        statusEl.classList.add('pop-in');
                    } else {
                        activePopup.setHTML(popupHTML(p));
                        wireVideoInPopup(p);
                    }
                    animateOpen(activePopup);
                } catch(e) {
                    activePopup.setHTML(popupHTML(p));
                }
            }
        }
        
        function preloadWeatherAll() {
            const queue = feats.filter(f => !f.properties.wx).map(f => f.properties._id);
            let inFlight = 0, idx = 0, maxConcurrent = 4;
            function next() {
                while (inFlight < maxConcurrent && idx < queue.length) {
                    const id = queue[idx++];
                    inFlight++;
                    const f = feats.find(x => x.properties._id === id);
                    if (!f) {
                        inFlight--;
                        continue;
                    }
                    getWx(f.properties.lat, f.properties.lon).then(res => {
                        if (res && res.cw) {
                            f.properties.wx = true;
                            updateStatusAndRefresh(f, res.cw, res.tz);
                        }
                    }).finally(() => {
                        inFlight--;
                        next();
                    });
                }
            }
            next();
        }
        
        // Selection + motion
        let activePopup = null, previewPopup = null, previewId = null, selectedId = null, moveLock = false, hoverDismissTimer = null;
        
        function cancelHoverDismiss() {
            if (hoverDismissTimer) {
                clearTimeout(hoverDismissTimer);
                hoverDismissTimer = null;
            }
        }
        
        function scheduleHoverDismiss(ms = 2000) {
            cancelHoverDismiss();
            hoverDismissTimer = setTimeout(() => {
                if (previewPopup) {
                    previewPopup.remove();
                    previewPopup = null;
                }
            }, ms);
        }
        
        function dismissPreview() {
            cancelHoverDismiss();
            if (previewPopup) {
                try {
                    previewPopup.remove();
                } catch(e) {}
                previewPopup = null;
                previewId = null;
            }
        }
        
        function resetCamera() {
            selectedId = null;
            try {
                map.stop();
            } catch(e) {}
            map.flyTo({
                center: startCenter,
                zoom: startZoom,
                pitch: 0,
                bearing: 0,
                duration: 2200,
                curve: 1.25,
                speed: 1.2,
                easing: t => 1 - Math.pow(1 - t, 3),
                essential: true
            });
        }
        
        function openPopupAt(f) {
            if (activePopup) {
                try {
                    activePopup.remove();
                } catch(e) {}
                activePopup = null;
            }
            dismissPreview();
            const newPopup = new mapboxgl.Popup({offset: [0, 25], closeButton: true})
                .setLngLat(f.geometry.coordinates)
                .setHTML(popupHTML(f.properties))
                .addTo(map);
            activePopup = newPopup;
            animateOpen(activePopup);
            try {
                wireVideoInPopup(f.properties);
            } catch(_e) {}
            try {
                newPopup.on('close', () => {
                    if (activePopup === newPopup) {
                        activePopup = null;
                        resetCamera();
                    }
                });
            } catch(e) {}
        }
        
        function centerThenRooftop(target) {
            if (moveLock) return Promise.resolve();
            moveLock = true;
            try {
                map.stop();
            } catch(e) {}
            return new Promise(resolve => {
                const wrap = document.getElementById('map-wrap');
                const sidebarOpen = wrap?.classList.contains('sidebar-open');
                const xOffset = sidebarOpen ? 200 : 0;
                const yOffset = 180;
                map.flyTo({
                    center: target,
                    zoom: 18.6,
                    pitch: 72,
                    bearing: -28,
                    offset: [xOffset, yOffset],
                    duration: 2300,
                    curve: 1.4,
                    speed: 1.1,
                    easing: t => 1 - Math.pow(1 - t, 3),
                    essential: true
                });
                map.once('moveend', () => {
                    moveLock = false;
                    resolve();
                });
            }).catch(() => {
                moveLock = false;
            });
        }
        
        function goTo(id) {
            if (selectedId === id) return;
            const f = feats.find(x => x.properties._id === id);
            if (!f) return;
            selectedId = id;
            openPopupAt(f);
            centerThenRooftop(f.geometry.coordinates);
        }
        
        // Map events
        map.on('mouseenter', 'biz', e => {
            map.getCanvas().style.cursor = 'pointer';
            const f = e.features && e.features[0];
            if (!f) return;
            cancelHoverDismiss();
            if (selectedId === f.properties._id) return;
            if (previewPopup && previewId === f.properties._id) return;
            if (previewPopup) {
                previewPopup.remove();
                previewPopup = null;
            }
            const p = f.properties;
            const linkURL = resolveLink(p.linkLabel) || resolveLink(p.title) || null;
            const buLbl = formatBULabel(p.bu, p.buHq);
            const iconClass = buIcon(buLbl);
            const buBadge = buLbl ? `<div class="popup-badge"><i class="fa-solid ${iconClass}"></i><span>${buLbl}</span></div>` : '';
            const addr = `<p class="popup-address">${formatAddress(p.address)}</p>`;
            // Display location title - use title_override if available, otherwise use title/heading
            const locationTitle = p.title_override || p.title || p.heading || '';
            const titleDisplay = locationTitle ? `<h3 class="popup-title">${locationTitle}</h3>` : '';
            // Keep the BU-based title as fallback if no location title exists
            const buTitle = !locationTitle ? `<h3 class="popup-title">${p.buHq === 'Aerospace partner' ? 'Bauer' : (p.bu || '') + (p.bu ? ' Site' : '')}</h3>` : '';
            const finalTitle = titleDisplay || buTitle;
            const ctaText = settings.ctaText || 'Click for more';
            const ctaClasses = settings.ctaClasses || 'map-cta-btn';
            const cta = `<button type="button" class="${ctaClasses}" data-id="${p._id}" data-lat="${f.geometry.coordinates[1]}" data-lng="${f.geometry.coordinates[0]}">${ctaText}</button>`;
            previewPopup = new mapboxgl.Popup({offset: 12, closeButton: false, closeOnClick: false, closeOnMove: false})
                .setLngLat(f.geometry.coordinates)
                .setHTML(`<div class="popup-inner popup-fade" style="pointer-events:auto">${buBadge}${finalTitle}${addr}${cta}</div>`)
                .addTo(map);
            previewId = f.properties._id;
            try {
                const el = previewPopup.getElement();
                if (el) {
                    el.addEventListener('mouseenter', () => cancelHoverDismiss(), {passive: true});
                    el.addEventListener('mouseleave', () => scheduleHoverDismiss(2000), {passive: true});
                    el.addEventListener('click', ev => {
                        // Check if clicked element is the CTA button (by data-id attribute)
                        const btn = ev.target.closest('button[data-id]');
                        if (btn && btn.getAttribute('data-id')) {
                            ev.preventDefault();
                            ev.stopPropagation();
                            cancelHoverDismiss();
                            if (previewPopup) {
                                previewPopup.remove();
                                previewPopup = null;
                            }
                            const id = Number(btn.getAttribute('data-id'));
                            const lat = parseFloat(btn.getAttribute('data-lat') || 'NaN');
                            const lng = parseFloat(btn.getAttribute('data-lng') || 'NaN');
                            const fById = feats.find(x => x.properties._id === id);
                            if (fById) {
                                goTo(id);
                            } else if (Number.isFinite(lat) && Number.isFinite(lng)) {
                                centerThenRooftop([lng, lat]);
                            }
                        }
                    }, {passive: false});
                }
            } catch(err) {}
        });
        
        map.on('mouseleave', 'biz', () => {
            map.getCanvas().style.cursor = '';
            scheduleHoverDismiss(2000);
        });
        
        // Region hover for sales managers
        let regionHoverPopup = null;
        let regionHoverTimeout = null;
        let lastHoveredRegion = null;
        
        // Reverse geocoding cache
        const reverseGeocodeCache = new Map();
        
        function reverseGeocode(lng, lat) {
            const cacheKey = `${lng.toFixed(2)},${lat.toFixed(2)}`;
            if (reverseGeocodeCache.has(cacheKey)) {
                return Promise.resolve(reverseGeocodeCache.get(cacheKey));
            }
            
            // Use Mapbox reverse geocoding (free tier allows reasonable usage)
            return fetch(`https://api.mapbox.com/geocoding/v5/mapbox.places/${lng},${lat}.json?access_token=${apiKey}&types=region,place`)
                .then(r => r.json())
                .then(data => {
                    let region = null;
                    let country = null;
                    
                    if (data.features && data.features.length > 0) {
                        // Look for region (state) or place
                        for (const feature of data.features) {
                            const context = feature.context || [];
                            for (const ctx of context) {
                                if (ctx.id && ctx.id.startsWith('region')) {
                                    region = ctx.text;
                                    break;
                                }
                                if (ctx.id && ctx.id.startsWith('country')) {
                                    country = ctx.text;
                                }
                            }
                            if (feature.place_type && feature.place_type.includes('region')) {
                                region = feature.text;
                            }
                            if (feature.place_type && feature.place_type.includes('country')) {
                                country = feature.text;
                            }
                        }
                    }
                    
                    const result = { region, country };
                    reverseGeocodeCache.set(cacheKey, result);
                    return result;
                })
                .catch(() => ({ region: null, country: null }));
        }
        
        function showRegionSalesManagers(lng, lat) {
            if (regionHoverTimeout) {
                clearTimeout(regionHoverTimeout);
            }
            
            regionHoverTimeout = setTimeout(() => {
                reverseGeocode(lng, lat).then(({ region, country }) => {
                    console.log('[SalesManagers] Reverse geocode result', { lng, lat, region, country });
                    if (!region && !country) return;
                    
                    const hoverStates = [];
                    const hoverCountries = [];
                    const stateCode = stateNameToCode(region);
                    if (stateCode) {
                        hoverStates.push(stateCode);
                    }
                    if (country) {
                        hoverCountries.push(country);
                    }
                    console.log('[SalesManagers] Hover coverage lookup', { hoverStates, hoverCountries });
                    
                    const matchingManagers = salesManagers.filter(manager => {
                        const matches = managerMatchesCoverage(manager, hoverStates, hoverCountries);
                        if (matches) {
                            console.log('[SalesManagers] Hover match', { manager, hoverStates, hoverCountries });
                        }
                        return matches;
                    });
                    
                    if (matchingManagers.length === 0) {
                        if (regionHoverPopup) {
                            regionHoverPopup.remove();
                            regionHoverPopup = null;
                        }
                        return;
                    }
                    
                    // Don't recreate popup if same region
                    const currentRegion = region || country;
                    if (lastHoveredRegion === currentRegion && regionHoverPopup) {
                        return;
                    }
                    lastHoveredRegion = currentRegion;
                    
                    // Remove existing popup
                    if (regionHoverPopup) {
                        regionHoverPopup.remove();
                    }
                    
                    // Create popup with sales managers
                    const managersHTML = matchingManagers.map(formatSalesManagerHTML).join('');
                    const regionName = region || country || 'Region';
                    const popupContent = `<div style="max-width: 400px; max-height: 500px; overflow-y: auto;">
                        <h3 style="margin: 0 0 16px 0; color: #fff; font-size: 1.2em; border-bottom: 1px solid var(--border); padding-bottom: 8px;">Sales Managers - ${regionName}</h3>
                        ${managersHTML}
                    </div>`;
                    
                    regionHoverPopup = new mapboxgl.Popup({
                        offset: 12,
                        closeButton: true,
                        closeOnClick: false,
                        closeOnMove: false,
                        className: 'region-sales-managers-popup'
                    })
                        .setLngLat([lng, lat])
                        .setHTML(popupContent)
                        .addTo(map);
                });
            }, 500); // Debounce: wait 500ms before showing popup
        }
        
        function hideRegionSalesManagers() {
            if (regionHoverTimeout) {
                clearTimeout(regionHoverTimeout);
                regionHoverTimeout = null;
            }
            if (regionHoverPopup) {
                regionHoverPopup.remove();
                regionHoverPopup = null;
                lastHoveredRegion = null;
            }
        }
        
        // Add mousemove handler for region detection (only when not hovering over markers)
        let isHoveringMarker = false;
        map.on('mouseenter', 'biz', () => {
            isHoveringMarker = true;
            hideRegionSalesManagers();
        });
        map.on('mouseleave', 'biz', () => {
            isHoveringMarker = false;
        });
        
        map.on('mousemove', (e) => {
            // Only show region popup if not hovering over a marker and not clicking
            if (isHoveringMarker || !e.lngLat) return;
            
            // Don't show if there's an active popup or preview popup
            if (activePopup || previewPopup) {
                hideRegionSalesManagers();
                return;
            }
            
            console.log('[SalesManagers] map mousemove', {
                lng: e.lngLat.lng,
                lat: e.lngLat.lat,
                isHoveringMarker,
                hasActivePopup: !!activePopup,
                hasPreviewPopup: !!previewPopup
            });
            showRegionSalesManagers(e.lngLat.lng, e.lngLat.lat);
        });
        
        map.on('click', () => {
            hideRegionSalesManagers();
        });
        
        map.on('click', 'biz', e => {
            const f = e.features && e.features[0];
            if (!f) return;
            e.preventDefault();
            if (e.originalEvent) e.originalEvent.preventDefault();
            cancelHoverDismiss();
            if (previewPopup) {
                previewPopup.remove();
                previewPopup = null;
            }
            goTo(f.properties._id);
        });
        
        // Video overlay wiring
        function wireVideoInPopup(p) {
            try {
                const popupEl = activePopup?.getElement?.();
                if (!popupEl) return;
                const videoDiv = popupEl.querySelector('.popup-video');
                if (!videoDiv) return;
                const src = videoDiv.getAttribute('data-src');
                const icon = popupEl.querySelector('.pv-icon');
                if (icon) {
                    icon.addEventListener('click', () => openVideoOverlay(src), {passive: true});
                }
            } catch(_) {}
        }
        
        const videoOverlay = document.getElementById('videoOverlay');
        function openVideoOverlay(src) {
            if (!videoOverlay) return;
            const iframe = videoOverlay.querySelector('iframe');
            if (iframe) {
                const url = (src || '') + (src && src.includes('?') ? '&' : '?') + 'autoplay=1&controls=1';
                iframe.src = url;
            }
            videoOverlay.classList.add('open');
        }
        
        if (videoOverlay) {
            videoOverlay.addEventListener('click', e => {
                const isClose = e.target.classList.contains('vo-close') || e.target === videoOverlay;
                if (isClose) {
                    const iframe = videoOverlay.querySelector('iframe');
                    if (iframe) {
                        iframe.src = '';
                    }
                    videoOverlay.classList.remove('open');
                }
            }, {passive: true});
        }
        
        // Filter markers on map based on BU
        function applyMapFilter() {
            const buSel = (buFilterEl?.value || 'all');
            if (!map.getLayer('biz')) return;
            if (!buSel || buSel === 'all') {
                map.setFilter('biz', null);
                return;
            }
            const buSelLower = buSel.toLowerCase();
            map.setFilter('biz', ["==", ["downcase", ["get", "buEffective"]], buSelLower]);
        }
        
        // Toggle marker visibility based on current filter mode
        function updateMarkerVisibility() {
            // Wait for map to be ready if needed
            if (!map.isStyleLoaded()) {
                map.once('style.load', () => {
                    updateMarkerVisibility();
                });
                return;
            }
            
            if (!map.getLayer('biz')) {
                console.log('biz layer not found, will retry...');
                // Retry after a short delay in case layer is still being added
                setTimeout(() => {
                    if (map.getLayer('biz')) {
                        updateMarkerVisibility();
                    }
                }, 100);
                return;
            }
            
            try {
                if (currentFilter === 'locations') {
                    // Show markers in locations mode
                    map.setLayoutProperty('biz', 'visibility', 'visible');
                    console.log('Markers set to visible (locations mode)');
                } else if (currentFilter === 'global-reps' || currentFilter === 'outside-reps') {
                    // Hide markers in reps mode
                    map.setLayoutProperty('biz', 'visibility', 'none');
                    console.log('Markers set to hidden (reps mode):', currentFilter);
                }
            } catch (e) {
                console.error('Error updating marker visibility:', e);
            }
        }
        
        // Populate filter dropdown
        function populateFilter() {
            if (!buFilterEl) return;
            const categories = new Set();
            feats.forEach(f => {
                const bu = f.properties.buEffective || f.properties.bu || '';
                if (bu) categories.add(bu);
            });
            
            // Hide filter if no categories exist
            if (categories.size === 0) {
                buFilterEl.style.display = 'none';
                return;
            }
            
            // Show filter if it was hidden
            buFilterEl.style.display = 'block';
            
            const currentValue = buFilterEl.value;
            const existingOptions = Array.from(buFilterEl.options).map(opt => opt.value);
            
            // Only update if categories have changed
            const currentCategories = new Set(existingOptions.filter(v => v !== 'all'));
            const categoriesChanged = categories.size !== currentCategories.size || 
                Array.from(categories).some(cat => !currentCategories.has(cat));
            
            if (categoriesChanged) {
                buFilterEl.innerHTML = '<option value="all">All business units</option>';
                categories.forEach(cat => {
                    const option = document.createElement('option');
                    option.value = cat;
                    option.textContent = cat;
                    buFilterEl.appendChild(option);
                });
                if (currentValue && Array.from(categories).includes(currentValue)) {
                    buFilterEl.value = currentValue;
                }
            }
        }
        
        // Sidebar toggle
        const sidebarTab = document.getElementById('sidebarTab');
        if (sidebarTab) {
            sidebarTab.addEventListener('click', e => {
                e.preventDefault();
                const wrap = document.getElementById('map-wrap');
                if (wrap) {
                    wrap.classList.toggle('sidebar-open');
                    setTimeout(() => map.resize(), 300);
                }
            }, {passive: false});
        }
        
        // Theme + reset
        const themeToggle = document.getElementById('themeToggle');
        if (themeToggle) {
            themeToggle.addEventListener('click', e => {
                e.preventDefault();
                currentStyle = currentStyle === DARK_STYLE ? LIGHT_STYLE : DARK_STYLE;
                map.setStyle(currentStyle);
            }, {passive: false});
        }
        
        const resetBtn = document.getElementById('resetBtn');
        if (resetBtn) {
            resetBtn.addEventListener('click', e => {
                e.preventDefault();
                // Clear all highlights when resetting
                clearAllHighlights();
                if (activePopup) {
                    const old = activePopup;
                    activePopup = null;
                    animateClose(old, () => old.remove());
                }
                resetCamera();
            }, {passive: false});
        }
        
        // Prevent hash clicks
        function blockHashClicks(e) {
            const wrap = document.getElementById('map-wrap');
            if (!wrap) return;
            const a = e.target.closest('a');
            if (!a || !wrap.contains(a)) return;
            const href = (a.getAttribute('href') || '').trim();
            if (href && href.charAt(0) === '#') {
                e.preventDefault();
                e.stopImmediatePropagation();
                return false;
            }
        }
        
        document.addEventListener('click', blockHashClicks, true);
        document.addEventListener('click', blockHashClicks, false);
        
        const mapWrap = document.getElementById('map-wrap');
        if (mapWrap) {
            mapWrap.addEventListener('click', function(e) {
                const a = e.target.closest('a');
                if (!a) return;
                const href = (a.getAttribute('href') || '').trim();
                if (!href || href === '#' || href.toLowerCase().startsWith('javascript:')) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                }
            }, {capture: true, passive: false});
        }
        
        // Wire on style load
        map.on('style.load', () => {
            add3DBuildings();
            wireLayers();
        });
        
        // Initialize sidebar state - open by default on desktop
        function initializeSidebarState() {
            const wrap = document.getElementById('map-wrap');
            if (wrap) {
                // Start with sidebar open on all screen sizes (desktop and mobile)
                wrap.classList.add('sidebar-open');
            }
        }
        
        // Initial render
        initializeSidebarState();
        buildList();
        map.once('load', () => {
            if (settings.showWeather) {
                preloadWeatherAll();
            }
            populateFilter();
        });
        
        // Deep-linking support
        function parseLocFromURL() {
            try {
                const sp = new URLSearchParams(window.location.search);
                let v = sp.get('loc');
                if (!v) {
                    const h = window.location.hash.replace(/^#/, '');
                    if (h) {
                        const hs = new URLSearchParams(h.includes('=') ? h : `loc=${h}`);
                        v = hs.get('loc');
                    }
                }
                const id = Number(v);
                return Number.isFinite(id) ? id : null;
            } catch(_) {
                return null;
            }
        }
        
        function scrollToMap() {
            try {
                document.getElementById('map-wrap')?.scrollIntoView({behavior: 'smooth', block: 'start'});
            } catch(_) {}
        }
        
        function updateDeepLink(id) {
            try {
                const url = new URL(window.location.href);
                url.searchParams.set('loc', String(id));
                history.replaceState(null, '', url.toString());
            } catch(_) {}
        }
        
        function handleDeepLink() {
            const id = parseLocFromURL();
            if (id) {
                const run = () => {
                    scrollToMap();
                    setTimeout(() => goTo(id), 250);
                };
                if (feats?.length) {
                    setTimeout(run, 150);
                } else {
                    map.once('load', () => setTimeout(run, 150));
                }
            }
        }
        
        // Global click handler to append UTM parameters to website links
        // This catches any dynamically created links or links that might have been missed
        document.addEventListener('click', function(e) {
            const link = e.target.closest('a[href]');
            if (!link) return;
            
            const href = link.getAttribute('href');
            if (!href || href === '#' || href.startsWith('javascript:') || href.startsWith('tel:') || href.startsWith('mailto:')) {
                return;
            }
            
            // Only process external website links
            if (href.startsWith('http') && !href.includes('maps.google.com') && !href.includes('google.com/maps')) {
                // Check if link is within the map-wrap (our map container)
                const mapWrap = document.getElementById('map-wrap');
                if (mapWrap && mapWrap.contains(link)) {
                    // Check if UTM params are already in the URL
                    try {
                        const url = new URL(href);
                        const utmParams = getUTMParams();
                        let hasUTM = false;
                        
                        // Check if any UTM params are already present
                        Object.keys(utmParams).forEach(key => {
                            if (url.searchParams.has(key)) {
                                hasUTM = true;
                            }
                        });
                        
                        // If no UTM params, append them
                        if (!hasUTM && Object.keys(utmParams).length > 0) {
                            Object.keys(utmParams).forEach(key => {
                                if (!url.searchParams.has(key)) {
                                    url.searchParams.set(key, utmParams[key]);
                                }
                            });
                            link.setAttribute('href', url.toString());
                        }
                    } catch(err) {
                        // If URL parsing fails, try to append UTM params manually
                        try {
                            const utmParams = getUTMParams();
                            if (Object.keys(utmParams).length > 0) {
                                const separator = href.includes('?') ? '&' : '?';
                                const utmString = Object.keys(utmParams).map(key => 
                                    encodeURIComponent(key) + '=' + encodeURIComponent(utmParams[key])
                                ).join('&');
                                link.setAttribute('href', href + separator + utmString);
                            }
                        } catch(err2) {
                            // Silently fail if we can't append UTM params
                        }
                    }
                }
            }
        }, true); // Use capture phase to catch links before they navigate
        
        // Keep URL in sync when user selects from sidebar or map
        const _goToOriginal = goTo;
        goTo = function(id) {
            _goToOriginal(id);
            updateDeepLink(id);
        };
        
        // On first load, honor deep link param
        handleDeepLink();
    }
    
})(jQuery);

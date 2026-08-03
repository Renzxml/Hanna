// ===== PIN Screen =====
(function () {
  const CORRECT  = '07032026';
  const MAX      = 8;
  let   entry    = '';

  const pinEl   = document.getElementById('pinScreen');
  const introEl = document.getElementById('introScreen');
  const dots    = document.querySelectorAll('#pinDots span');
  const errEl   = document.getElementById('pinError');
  const lockEl  = document.getElementById('pinLock');

  // Spawn petals inside PIN screen
  const pinPetals = document.getElementById('pinPetalContainer');
  if (pinPetals) {
    const icons = ['🌸','🌼','🍰','🧁','🌷','🍫','🍭','🦋','✨'];
    for (let i = 0; i < 14; i++) {
      const p = document.createElement('span');
      p.className = 'petal';
      p.textContent = icons[Math.floor(Math.random() * icons.length)];
      p.style.left = Math.random() * 100 + 'vw';
      p.style.fontSize = (0.9 + Math.random() * 1.0) + 'rem';
      const dur = 5 + Math.random() * 7;
      p.style.animationDuration = dur + 's';
      p.style.animationDelay = -(Math.random() * dur) + 's';
      pinPetals.appendChild(p);
    }
  }

  function updateDots() {
    dots.forEach((d, i) => d.classList.toggle('filled', i < entry.length));
  }

  window.pinPress = function (digit) {
    if (entry.length >= MAX) return;
    entry += digit;
    updateDots();
    errEl.textContent = '';
    if (entry.length === MAX) window.pinSubmit();
  };

  window.pinClear = function () {
    entry = entry.slice(0, -1);
    updateDots();
    errEl.textContent = '';
  };

  window.pinSubmit = function () {
    if (entry === CORRECT) {
      lockEl.textContent = '🔓';
      lockEl.classList.add('unlock');
      errEl.textContent = '';
      setTimeout(() => {
        pinEl.classList.add('hidden');      // hide PIN screen
        introEl.classList.remove('hidden'); // reveal envelope screen
      }, 700);
    } else {
      errEl.textContent = 'Wrong PIN, try again 💛';
      dots.forEach(d => {
        d.classList.add('shake');
        setTimeout(() => d.classList.remove('shake'), 400);
      });
      entry = '';
      updateDots();
    }
  };

  // Keyboard support
  document.addEventListener('keydown', (e) => {
    if (pinEl.classList.contains('hidden')) return;
    if (e.key >= '0' && e.key <= '9') window.pinPress(e.key);
    else if (e.key === 'Backspace') window.pinClear();
    else if (e.key === 'Enter') window.pinSubmit();
  });
})();

// ===== Visitor Logger =====
(function logVisit() {
  // Detect device type
  const ua = navigator.userAgent;

  function getDevice() {
    if (/tablet|ipad|playbook|silk/i.test(ua)) return 'Tablet';
    if (/mobile|iphone|ipod|android|blackberry|mini|windows\sce|palm/i.test(ua)) return 'Mobile';
    return 'Desktop';
  }

  function getOS() {
    if (/windows nt 10/i.test(ua))  return 'Windows 10/11';
    if (/windows nt 6.3/i.test(ua)) return 'Windows 8.1';
    if (/windows/i.test(ua))        return 'Windows';
    if (/mac os x/i.test(ua))       return 'macOS';
    if (/iphone os/i.test(ua))      return 'iOS';
    if (/android/i.test(ua))        return 'Android';
    if (/linux/i.test(ua))          return 'Linux';
    return 'Unknown OS';
  }

  function getBrowser() {
    if (/edg\//i.test(ua))     return 'Edge';
    if (/opr\//i.test(ua))     return 'Opera';
    if (/chrome/i.test(ua))    return 'Chrome';
    if (/safari/i.test(ua))    return 'Safari';
    if (/firefox/i.test(ua))   return 'Firefox';
    if (/msie|trident/i.test(ua)) return 'Internet Explorer';
    return 'Unknown Browser';
  }

  const payload = {
    device:     getDevice(),
    os:         getOS(),
    browser:    getBrowser(),
    screenSize: `${window.screen.width}x${window.screen.height}`,
    language:   navigator.language || 'unknown',
    timezone:   Intl.DateTimeFormat().resolvedOptions().timeZone || 'unknown',
    localTime:  new Date().toLocaleString(),
    referrer:   document.referrer || 'direct',
  };

  fetch('log.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  }).catch(() => { /* silent fail — don't break the experience */ });
})();


(function spawnPetals() {
  const container = document.getElementById('petalContainer');
  if (!container) return;
  const icons = ['🌸', '🌼', '🍰', '🧁', '🌷', '🍫', '🍭', '🦋', '✨'];
  for (let i = 0; i < 18; i++) {
    const p = document.createElement('span');
    p.className = 'petal';
    p.textContent = icons[Math.floor(Math.random() * icons.length)];
    p.style.left = Math.random() * 100 + 'vw';
    p.style.fontSize = (0.9 + Math.random() * 1.1) + 'rem';
    const dur = 5 + Math.random() * 7;
    p.style.animationDuration = dur + 's';
    p.style.animationDelay = -(Math.random() * dur) + 's';
    container.appendChild(p);
  }
})();

// ===== Envelope open + transition to letter =====
const openBtn     = document.getElementById('openBtn');
const envelope    = document.getElementById('envelope');
const introScreen = document.getElementById('introScreen');
const bgMusic     = document.getElementById('bgMusic');
const musicToggle = document.getElementById('musicToggle');

openBtn.addEventListener('click', () => {
  openBtn.disabled = true;

  // 1. Animate envelope opening
  envelope.classList.add('opening');

  // 2. Start music (user gesture unlocks autoplay)
  bgMusic.volume = 0.5;
  bgMusic.play().catch(() => {/* blocked by browser, user can unmute manually */});

  // 3. After flap animation settles, fade out intro and show the letter
  setTimeout(() => {
    introScreen.classList.add('hidden');
    musicToggle.classList.add('visible');
  }, 1200);
});

// ===== Mute toggle =====
musicToggle.addEventListener('click', () => {
  bgMusic.muted = !bgMusic.muted;
  musicToggle.textContent = bgMusic.muted ? '🔇' : '🎵';
  musicToggle.classList.toggle('muted', bgMusic.muted);
});

// ===== Video — fade music out on play, fade back in on pause/end =====
(function () {
  const video = document.querySelector('video');
  if (!video) return;

  let fadeInterval = null;
  const FADE_STEP = 0.05;
  const FADE_INTERVAL_MS = 80;
  const TARGET_LOW = 0.07;   // volume while video plays
  const TARGET_FULL = 0.5;   // volume when music resumes

  function fadeTo(target) {
    clearInterval(fadeInterval);
    fadeInterval = setInterval(() => {
      const diff = target - bgMusic.volume;
      if (Math.abs(diff) <= FADE_STEP) {
        bgMusic.volume = target;
        clearInterval(fadeInterval);
      } else {
        bgMusic.volume += diff > 0 ? FADE_STEP : -FADE_STEP;
      }
    }, FADE_INTERVAL_MS);
  }

  video.addEventListener('play',  () => fadeTo(TARGET_LOW));
  video.addEventListener('pause', () => fadeTo(TARGET_FULL));
  video.addEventListener('ended', () => fadeTo(TARGET_FULL));
})();

// ===== Scroll reveal — fade sections in as they enter view =====
const revealEls = document.querySelectorAll('.letter-section, .section-divider');

const observer = new IntersectionObserver(
  (entries) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        entry.target.classList.add('visible');
        observer.unobserve(entry.target);
      }
    });
  },
  { threshold: 0.15 }
);

revealEls.forEach((el) => observer.observe(el));

// ===== Swipeable Gallery =====
(function () {
  const carousel     = document.getElementById('galleryCarousel');
  const dotsContainer = document.getElementById('galleryDots');
  const swipeHint    = document.getElementById('swipeHint');
  if (!carousel) return;

  function buildSlide(src, index) {
    const slide = document.createElement('div');
    slide.className = 'gallery-slide';
    const img = document.createElement('img');
    img.src = src + '?v=1';
    img.alt = 'Gallery photo ' + (index + 1);
    img.onerror = () => slide.classList.add('slide-no-img');
    slide.appendChild(img);
    return slide;
  }

  function buildDot(index, scrollToSlide) {
    const dot = document.createElement('button');
    dot.className = 'gallery-dot' + (index === 0 ? ' active' : '');
    dot.setAttribute('aria-label', 'Go to photo ' + (index + 1));
    dot.addEventListener('click', () => scrollToSlide(index));
    return dot;
  }

  function initCarousel(slides) {
    if (!slides.length) {
      carousel.innerHTML = '<p style="padding:2rem;color:#aaa;font-family:Caveat,cursive;font-size:1.1rem">No gallery photos yet — add some in the admin panel.</p>';
      return;
    }

    // Build slides
    slides.forEach((src, i) => carousel.appendChild(buildSlide(src, i)));

    // Build dots
    function scrollToSlide(i) {
      const slideWidth = carousel.querySelector('.gallery-slide').offsetWidth + 16;
      carousel.scrollTo({ left: slideWidth * i, behavior: 'smooth' });
    }

    function updateDots() {
      const slideWidth = carousel.querySelector('.gallery-slide').offsetWidth + 16;
      const index = Math.round(carousel.scrollLeft / slideWidth);
      dotsContainer.querySelectorAll('.gallery-dot').forEach((d, i) => {
        d.classList.toggle('active', i === index);
      });
    }

    slides.forEach((_, i) => {
      const dot = buildDot(i, scrollToSlide);
      dotsContainer.appendChild(dot);
    });

    carousel.addEventListener('scroll', updateDots, { passive: true });

    // Hide swipe hint after first interaction
    function hideHint() {
      if (swipeHint) {
        swipeHint.style.transition = 'opacity 0.5s ease';
        swipeHint.style.opacity = '0';
        setTimeout(() => swipeHint.remove(), 500);
      }
    }
    carousel.addEventListener('scroll', hideHint, { passive: true, once: true });
    carousel.addEventListener('touchstart', hideHint, { passive: true, once: true });

    // Mouse drag for desktop
    let isDown = false, startX, scrollStart;
    carousel.addEventListener('mousedown', (e) => {
      isDown = true;
      startX = e.pageX - carousel.offsetLeft;
      scrollStart = carousel.scrollLeft;
      carousel.style.scrollBehavior = 'auto';
    });
    carousel.addEventListener('mouseleave', () => { isDown = false; });
    carousel.addEventListener('mouseup', () => { isDown = false; carousel.style.scrollBehavior = 'smooth'; });
    carousel.addEventListener('mousemove', (e) => {
      if (!isDown) return;
      e.preventDefault();
      carousel.scrollLeft = scrollStart - (e.pageX - carousel.offsetLeft - startX);
    });
  }

  // Fetch gallery list from PHP, fall back to scanning up to 50 if PHP unavailable
  fetch('gallery.php')
    .then(r => r.json())
    .then(files => initCarousel(files))
    .catch(() => {
      // Static fallback: try gallery1..50 and load whichever exist
      const fallback = [];
      for (let i = 1; i <= 50; i++) fallback.push('media/gallery' + i + '.jpg');
      initCarousel(fallback);
    });
})();

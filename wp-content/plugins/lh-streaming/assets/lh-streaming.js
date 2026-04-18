(function () {
  'use strict';

  // YouTube Tracking Functions (global for YouTube API callbacks)
  function trackYTEvent(postId, event, watchTime) {
    if (!postId || !window.lhStreaming || !window.lhStreaming.ajaxUrl) return;
    var data = new FormData();
    data.append('action', 'lh_track_view');
    data.append('video_id', postId);
    data.append('event', event);
    data.append('watch_time', Math.floor(watchTime || 0));
    fetch(window.lhStreaming.ajaxUrl, { method: 'POST', body: data });
  }

  function updateYTWatchHistory(postId, progress) {
    if (!postId || !window.lhStreaming || !window.lhStreaming.ajaxUrl) return;
    var data = new FormData();
    data.append('action', 'lh_update_watch_progress');
    data.append('video_id', postId);
    data.append('progress', Math.floor(progress || 0));
    fetch(window.lhStreaming.ajaxUrl, { method: 'POST', body: data });
  }

  // Header scroll effect
  var header = document.getElementById('lh-header');
  if (header) {
    window.addEventListener('scroll', function() {
      if (window.scrollY > 50) {
        header.classList.add('scrolled');
      } else {
        header.classList.remove('scrolled');
      }
    });
  }

  // Search toggle
  var searchToggle = document.getElementById('lh-search-toggle');
  var searchContainer = document.getElementById('lh-search');
  var searchInput = document.getElementById('lh-search-input');
  
  if (searchToggle && searchContainer && searchInput) {
    searchToggle.addEventListener('click', function() {
      searchContainer.classList.toggle('open');
      if (searchContainer.classList.contains('open')) {
        searchInput.focus();
      }
    });
    
    // Close search on click outside
    document.addEventListener('click', function(e) {
      if (!searchContainer.contains(e.target) && searchContainer.classList.contains('open')) {
        searchContainer.classList.remove('open');
      }
    });
    
    // Search on Enter
    searchInput.addEventListener('keypress', function(e) {
      if (e.key === 'Enter' && searchInput.value.trim()) {
        window.location.href = '/?s=' + encodeURIComponent(searchInput.value.trim()) + '&post_type=lh_video';
      }
    });
  }

  function el(root, sel) {
    return root.querySelector(sel);
  }

  function els(root, sel) {
    return root.querySelectorAll(sel);
  }

  function fmtTime(sec) {
    if (!isFinite(sec) || sec < 0) return '0:00';
    var h = Math.floor(sec / 3600);
    var m = Math.floor((sec % 3600) / 60);
    var s = Math.floor(sec % 60);
    if (h > 0) {
      return h + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
    }
    return m + ':' + String(s).padStart(2, '0');
  }

  function loadScriptOnce(src) {
    return new Promise(function (resolve, reject) {
      if (!src) { resolve(); return; }
      if (document.querySelector('script[data-lh-src="' + src + '"]')) {
        resolve();
        return;
      }
      var s = document.createElement('script');
      s.async = true;
      s.src = src;
      s.dataset.lhSrc = src;
      s.onload = resolve;
      s.onerror = reject;
      document.head.appendChild(s);
    });
  }

  function parseOpt(opt) {
    try {
      return JSON.parse(atob(opt));
    } catch (e) {
      return null;
    }
  }

  function renderBrand(root, text) {
    var brand = el(root, '.lh-player__brand');
    if (!brand) return;
    if (text) {
      brand.textContent = text;
      brand.style.display = '';
    } else {
      brand.textContent = '';
      brand.style.display = 'none';
    }
  }

  function renderEmbed(root, provider, value) {
    var embed = el(root, '.lh-player__embed');
    var hlsWrap = el(root, '.lh-player__hls');
    if (!embed || !hlsWrap) return;

    hlsWrap.style.display = 'none';
    embed.style.display = '';

    if (provider === 'youtube') {
      var vid = value;
      var m = value.match(/(?:v=|youtu\.be\/)([A-Za-z0-9_-]{6,})/);
      if (m) vid = m[1];
      
      // Create unique ID for this player
      var playerId = 'yt-player-' + Math.random().toString(36).substr(2, 9);
      
      // Use youtube-nocookie with maximum branding hiding
      embed.innerHTML =
        '<div class="lh-embed-frame">' +
        '<div id="' + playerId + '"></div>' +
        '<div class="lh-player__embed-overlay"></div>' +
        '</div>';
      
      // Load YouTube IFrame API
      if (!window.YT) {
        var tag = document.createElement('script');
        tag.src = 'https://www.youtube.com/iframe_api';
        document.head.appendChild(tag);
      }
      
      // Initialize YouTube player with tracking
      function initYTPlayer() {
        var postId = root.dataset.postId;
        var viewTracked = false;
        var lastTrackedTime = 0;
        var trackingInterval = null;
        
        var player = new YT.Player(playerId, {
          videoId: vid,
          host: 'https://www.youtube-nocookie.com',
          playerVars: {
            rel: 0,
            modestbranding: 1,
            showinfo: 0,
            iv_load_policy: 3,
            disablekb: 1,
            fs: 0,
            playsinline: 1,
            controls: 1
          },
          events: {
            onStateChange: function(event) {
              // Track view on first play
              if (event.data === YT.PlayerState.PLAYING) {
                if (!viewTracked) {
                  trackYTEvent(postId, 'view', 0);
                  viewTracked = true;
                }
                // Start tracking interval
                if (!trackingInterval) {
                  trackingInterval = setInterval(function() {
                    var currentTime = player.getCurrentTime();
                    if (currentTime > lastTrackedTime) {
                      var watchedSince = currentTime - lastTrackedTime;
                      trackYTEvent(postId, 'watch', watchedSince);
                      updateYTWatchHistory(postId, currentTime);
                      lastTrackedTime = currentTime;
                    }
                  }, 30000);
                }
              }
              // Track on pause
              if (event.data === YT.PlayerState.PAUSED) {
                var currentTime = player.getCurrentTime();
                if (currentTime > lastTrackedTime) {
                  var watchedSince = currentTime - lastTrackedTime;
                  trackYTEvent(postId, 'watch', watchedSince);
                  updateYTWatchHistory(postId, currentTime);
                  lastTrackedTime = currentTime;
                }
              }
              // Track on end
              if (event.data === YT.PlayerState.ENDED) {
                if (trackingInterval) {
                  clearInterval(trackingInterval);
                  trackingInterval = null;
                }
                trackYTEvent(postId, 'complete', player.getDuration());
                updateYTWatchHistory(postId, player.getDuration());
              }
            }
          }
        });
        
        // Store player reference
        root.__ytPlayer = player;
      }
      
      // Wait for API to load
      if (window.YT && window.YT.Player) {
        initYTPlayer();
      } else {
        window.onYouTubeIframeAPIReady = function() {
          initYTPlayer();
        };
      }
      
      return;
    }

    if (provider === 'vimeo_token') {
      var url = value;
      if (!/^https?:\/\//i.test(value)) {
        url = 'https://player.vimeo.com/video/' + encodeURIComponent(value);
      }
      embed.innerHTML =
        '<div class="lh-embed-frame"><iframe src="' +
        url.replace(/"/g, '%22') +
        '?title=0&byline=0&portrait=0" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy"></iframe></div>';
      return;
    }

    embed.innerHTML = '<div class="lh-player__error">Unsupported provider.</div>';
  }

  function destroyHls(root) {
    if (root.__lh_hls && typeof root.__lh_hls.destroy === 'function') {
      try { root.__lh_hls.destroy(); } catch (e) {}
    }
    root.__lh_hls = null;
  }

  function createModernControls(root, video, hls) {
    var controls = el(root, '.lh-controls');
    if (!controls) return;

    controls.innerHTML = '';
    controls.className = 'lh-controls lh-controls--modern';

    var progressWrap = document.createElement('div');
    progressWrap.className = 'lh-progress-wrap';
    var progressBar = document.createElement('div');
    progressBar.className = 'lh-progress-bar';
    var progressFill = document.createElement('div');
    progressFill.className = 'lh-progress-fill';
    var progressBuffer = document.createElement('div');
    progressBuffer.className = 'lh-progress-buffer';
    var progressHandle = document.createElement('div');
    progressHandle.className = 'lh-progress-handle';
    var progressTooltip = document.createElement('div');
    progressTooltip.className = 'lh-progress-tooltip';
    progressBar.appendChild(progressBuffer);
    progressBar.appendChild(progressFill);
    progressBar.appendChild(progressHandle);
    progressWrap.appendChild(progressBar);
    progressWrap.appendChild(progressTooltip);

    var bottomRow = document.createElement('div');
    bottomRow.className = 'lh-controls__row';

    var leftGroup = document.createElement('div');
    leftGroup.className = 'lh-controls__left';

    var btnPlay = document.createElement('button');
    btnPlay.className = 'lh-btn lh-btn--play';
    btnPlay.innerHTML = '<svg viewBox="0 0 24 24"><path class="play-icon" d="M8 5v14l11-7z"/><path class="pause-icon" d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>';
    btnPlay.title = 'Play/Pause (Space)';

    var btnRewind = document.createElement('button');
    btnRewind.className = 'lh-btn lh-btn--rewind';
    btnRewind.innerHTML = '<svg viewBox="0 0 24 24"><path d="M11 18V6l-8.5 6 8.5 6zm.5-6l8.5 6V6l-8.5 6z"/></svg>';
    btnRewind.title = 'Rewind 10s (←)';

    var btnForward = document.createElement('button');
    btnForward.className = 'lh-btn lh-btn--forward';
    btnForward.innerHTML = '<svg viewBox="0 0 24 24"><path d="M4 18l8.5-6L4 6v12zm9-12v12l8.5-6L13 6z"/></svg>';
    btnForward.title = 'Forward 10s (→)';

    var volWrap = document.createElement('div');
    volWrap.className = 'lh-volume-wrap';
    var btnMute = document.createElement('button');
    btnMute.className = 'lh-btn lh-btn--mute';
    btnMute.innerHTML = '<svg viewBox="0 0 24 24"><path class="vol-high" d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/><path class="vol-mute" d="M16.5 12c0-1.77-1.02-3.29-2.5-4.03v2.21l2.45 2.45c.03-.2.05-.41.05-.63zm2.5 0c0 .94-.2 1.82-.54 2.64l1.51 1.51C20.63 14.91 21 13.5 21 12c0-4.28-2.99-7.86-7-8.77v2.06c2.89.86 5 3.54 5 6.71zM4.27 3L3 4.27 7.73 9H3v6h4l5 5v-6.73l4.25 4.25c-.67.52-1.42.93-2.25 1.18v2.06c1.38-.31 2.63-.95 3.69-1.81L19.73 21 21 19.73l-9-9L4.27 3zM12 4L9.91 6.09 12 8.18V4z"/></svg>';
    btnMute.title = 'Mute (M)';
    var volSlider = document.createElement('input');
    volSlider.type = 'range';
    volSlider.className = 'lh-volume-slider';
    volSlider.min = '0';
    volSlider.max = '1';
    volSlider.step = '0.05';
    volSlider.value = '1';
    volWrap.appendChild(btnMute);
    volWrap.appendChild(volSlider);

    var timeDisplay = document.createElement('span');
    timeDisplay.className = 'lh-time-display';
    timeDisplay.textContent = '0:00 / 0:00';

    leftGroup.appendChild(btnPlay);
    leftGroup.appendChild(btnRewind);
    leftGroup.appendChild(btnForward);
    leftGroup.appendChild(volWrap);
    leftGroup.appendChild(timeDisplay);

    var rightGroup = document.createElement('div');
    rightGroup.className = 'lh-controls__right';

    var settingsWrap = document.createElement('div');
    settingsWrap.className = 'lh-settings-wrap';
    var btnSettings = document.createElement('button');
    btnSettings.className = 'lh-btn lh-btn--settings';
    btnSettings.innerHTML = '<svg viewBox="0 0 24 24"><path d="M19.14 12.94c.04-.31.06-.63.06-.94 0-.31-.02-.63-.06-.94l2.03-1.58c.18-.14.23-.41.12-.61l-1.92-3.32c-.12-.22-.37-.29-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54c-.04-.24-.24-.41-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.04.31-.06.63-.06.94s.02.63.06.94l-2.03 1.58c-.18.14-.23.41-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6c-1.98 0-3.6-1.62-3.6-3.6s1.62-3.6 3.6-3.6 3.6 1.62 3.6 3.6-1.62 3.6-3.6 3.6z"/></svg>';
    btnSettings.title = 'Settings';
    var settingsMenu = document.createElement('div');
    settingsMenu.className = 'lh-settings-menu';
    settingsMenu.style.display = 'none';
    settingsWrap.appendChild(btnSettings);
    settingsWrap.appendChild(settingsMenu);

    var btnPip = document.createElement('button');
    btnPip.className = 'lh-btn lh-btn--pip';
    btnPip.innerHTML = '<svg viewBox="0 0 24 24"><path d="M19 7h-8v6h8V7zm2-4H3c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h18c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 16H3V5h18v14z"/></svg>';
    btnPip.title = 'Picture-in-Picture (P)';

    var btnFullscreen = document.createElement('button');
    btnFullscreen.className = 'lh-btn lh-btn--fullscreen';
    btnFullscreen.innerHTML = '<svg viewBox="0 0 24 24"><path class="fs-enter" d="M7 14H5v5h5v-2H7v-3zm-2-4h2V7h3V5H5v5zm12 7h-3v2h5v-5h-2v3zM14 5v2h3v3h2V5h-5z"/><path class="fs-exit" d="M5 16h3v3h2v-5H5v2zm3-8H5v2h5V5H8v3zm6 11h2v-3h3v-2h-5v5zm2-11V5h-2v5h5V8h-3z"/></svg>';
    btnFullscreen.title = 'Fullscreen (F)';

    rightGroup.appendChild(settingsWrap);
    rightGroup.appendChild(btnPip);
    rightGroup.appendChild(btnFullscreen);

    bottomRow.appendChild(leftGroup);
    bottomRow.appendChild(rightGroup);

    controls.appendChild(progressWrap);
    controls.appendChild(bottomRow);

    var state = {
      playing: false,
      muted: false,
      volume: 1,
      fullscreen: false,
      settingsOpen: false
    };

    function updatePlayState() {
      state.playing = !video.paused;
      btnPlay.classList.toggle('playing', state.playing);
    }

    function updateProgress() {
      var cur = video.currentTime || 0;
      var dur = video.duration || 0;
      var pct = dur > 0 ? (cur / dur) * 100 : 0;
      progressFill.style.width = pct + '%';
      progressHandle.style.left = pct + '%';
      timeDisplay.textContent = fmtTime(cur) + ' / ' + fmtTime(dur);
    }

    function updateBuffer() {
      if (video.buffered.length > 0) {
        var buffEnd = video.buffered.end(video.buffered.length - 1);
        var dur = video.duration || 1;
        progressBuffer.style.width = (buffEnd / dur) * 100 + '%';
      }
    }

    function updateVolume() {
      state.muted = video.muted;
      state.volume = video.volume;
      volSlider.value = state.muted ? 0 : state.volume;
      btnMute.classList.toggle('muted', state.muted || state.volume === 0);
    }

    function updateFullscreen() {
      state.fullscreen = !!document.fullscreenElement;
      btnFullscreen.classList.toggle('active', state.fullscreen);
      root.classList.toggle('lh-player--fullscreen', state.fullscreen);
    }

    function seek(time) {
      video.currentTime = Math.max(0, Math.min(video.duration || 0, time));
    }

    function buildSettingsMenu() {
      settingsMenu.innerHTML = '';

      if (hls && hls.levels && hls.levels.length > 1) {
        var qualitySection = document.createElement('div');
        qualitySection.className = 'lh-settings-section';
        qualitySection.innerHTML = '<div class="lh-settings-title">Quality</div>';
        var qualityList = document.createElement('div');
        qualityList.className = 'lh-settings-list';

        var autoItem = document.createElement('button');
        autoItem.className = 'lh-settings-item' + (hls.currentLevel === -1 ? ' active' : '');
        autoItem.textContent = 'Auto';
        autoItem.onclick = function() { hls.currentLevel = -1; buildSettingsMenu(); };
        qualityList.appendChild(autoItem);

        hls.levels.forEach(function(level, i) {
          var item = document.createElement('button');
          item.className = 'lh-settings-item' + (hls.currentLevel === i ? ' active' : '');
          item.textContent = level.height + 'p';
          item.onclick = function() { hls.currentLevel = i; buildSettingsMenu(); };
          qualityList.appendChild(item);
        });
        qualitySection.appendChild(qualityList);
        settingsMenu.appendChild(qualitySection);
      }

      if (hls && hls.audioTracks && hls.audioTracks.length > 1) {
        var audioSection = document.createElement('div');
        audioSection.className = 'lh-settings-section';
        audioSection.innerHTML = '<div class="lh-settings-title">Audio</div>';
        var audioList = document.createElement('div');
        audioList.className = 'lh-settings-list';
        hls.audioTracks.forEach(function(track, i) {
          var item = document.createElement('button');
          item.className = 'lh-settings-item' + (hls.audioTrack === i ? ' active' : '');
          item.textContent = track.name || track.lang || ('Track ' + (i + 1));
          item.onclick = function() { hls.audioTrack = i; buildSettingsMenu(); };
          audioList.appendChild(item);
        });
        audioSection.appendChild(audioList);
        settingsMenu.appendChild(audioSection);
      }

      if (hls && hls.subtitleTracks && hls.subtitleTracks.length > 0) {
        var subSection = document.createElement('div');
        subSection.className = 'lh-settings-section';
        subSection.innerHTML = '<div class="lh-settings-title">Subtitles</div>';
        var subList = document.createElement('div');
        subList.className = 'lh-settings-list';

        var offItem = document.createElement('button');
        offItem.className = 'lh-settings-item' + (hls.subtitleTrack === -1 ? ' active' : '');
        offItem.textContent = 'Off';
        offItem.onclick = function() { hls.subtitleTrack = -1; buildSettingsMenu(); };
        subList.appendChild(offItem);

        hls.subtitleTracks.forEach(function(track, i) {
          var item = document.createElement('button');
          item.className = 'lh-settings-item' + (hls.subtitleTrack === i ? ' active' : '');
          item.textContent = track.name || track.lang || ('Subtitle ' + (i + 1));
          item.onclick = function() { hls.subtitleTrack = i; buildSettingsMenu(); };
          subList.appendChild(item);
        });
        subSection.appendChild(subList);
        settingsMenu.appendChild(subSection);
      }

      var speedSection = document.createElement('div');
      speedSection.className = 'lh-settings-section';
      speedSection.innerHTML = '<div class="lh-settings-title">Speed</div>';
      var speedList = document.createElement('div');
      speedList.className = 'lh-settings-list';
      [0.5, 0.75, 1, 1.25, 1.5, 2].forEach(function(speed) {
        var item = document.createElement('button');
        item.className = 'lh-settings-item' + (video.playbackRate === speed ? ' active' : '');
        item.textContent = speed === 1 ? 'Normal' : speed + 'x';
        item.onclick = function() { video.playbackRate = speed; buildSettingsMenu(); };
        speedList.appendChild(item);
      });
      speedSection.appendChild(speedList);
      settingsMenu.appendChild(speedSection);
    }

    btnPlay.onclick = function() {
      if (video.paused) video.play();
      else video.pause();
    };

    btnRewind.onclick = function() { seek(video.currentTime - 10); };
    btnForward.onclick = function() { seek(video.currentTime + 10); };

    btnMute.onclick = function() {
      video.muted = !video.muted;
      updateVolume();
    };

    volSlider.oninput = function() {
      video.volume = parseFloat(volSlider.value);
      video.muted = false;
      updateVolume();
    };

    btnSettings.onclick = function(e) {
      e.stopPropagation();
      state.settingsOpen = !state.settingsOpen;
      settingsMenu.style.display = state.settingsOpen ? '' : 'none';
      if (state.settingsOpen) buildSettingsMenu();
    };

    btnPip.onclick = function() {
      if (document.pictureInPictureElement) {
        document.exitPictureInPicture();
      } else if (video.requestPictureInPicture) {
        video.requestPictureInPicture();
      }
    };

    btnFullscreen.onclick = function() {
      var container = el(root, '.lh-player__stage') || root;
      if (document.fullscreenElement) {
        document.exitFullscreen();
      } else {
        container.requestFullscreen();
      }
    };

    var seeking = false;
    progressWrap.onmousedown = function(e) {
      seeking = true;
      updateSeek(e);
    };
    document.addEventListener('mousemove', function(e) {
      if (seeking) updateSeek(e);
      updateTooltip(e);
    });
    document.addEventListener('mouseup', function() { seeking = false; });

    function updateSeek(e) {
      var rect = progressBar.getBoundingClientRect();
      var pct = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
      seek(pct * (video.duration || 0));
    }

    function updateTooltip(e) {
      var rect = progressBar.getBoundingClientRect();
      if (e.clientX >= rect.left && e.clientX <= rect.right && e.clientY >= rect.top - 20 && e.clientY <= rect.bottom + 20) {
        var pct = (e.clientX - rect.left) / rect.width;
        var time = pct * (video.duration || 0);
        progressTooltip.textContent = fmtTime(time);
        progressTooltip.style.left = (pct * 100) + '%';
        progressTooltip.style.display = '';
      } else {
        progressTooltip.style.display = 'none';
      }
    }

    video.addEventListener('play', updatePlayState);
    video.addEventListener('pause', updatePlayState);
    video.addEventListener('timeupdate', updateProgress);
    video.addEventListener('progress', updateBuffer);
    video.addEventListener('volumechange', updateVolume);
    document.addEventListener('fullscreenchange', updateFullscreen);

    // Analytics tracking
    var postId = root.dataset.postId;
    var viewTracked = false;
    var lastTrackedTime = 0;
    var trackingInterval = null;

    function trackEvent(event, watchTime) {
      if (!postId || !window.lhStreaming || !window.lhStreaming.ajaxUrl) return;
      var data = new FormData();
      data.append('action', 'lh_track_view');
      data.append('video_id', postId);
      data.append('event', event);
      data.append('watch_time', Math.floor(watchTime || 0));
      fetch(window.lhStreaming.ajaxUrl, { method: 'POST', body: data });
    }

    function updateWatchHistory(progress) {
      if (!postId || !window.lhStreaming || !window.lhStreaming.ajaxUrl) return;
      var data = new FormData();
      data.append('action', 'lh_update_watch_progress');
      data.append('video_id', postId);
      data.append('progress', Math.floor(progress || 0));
      fetch(window.lhStreaming.ajaxUrl, { method: 'POST', body: data });
    }

    video.addEventListener('play', function() {
      if (!viewTracked) {
        trackEvent('view', 0);
        viewTracked = true;
      }
      // Track watch time every 30 seconds
      if (!trackingInterval) {
        trackingInterval = setInterval(function() {
          if (!video.paused && video.currentTime > lastTrackedTime) {
            var watchedSince = video.currentTime - lastTrackedTime;
            trackEvent('watch', watchedSince);
            updateWatchHistory(video.currentTime);
            lastTrackedTime = video.currentTime;
          }
        }, 30000);
      }
    });

    video.addEventListener('pause', function() {
      if (video.currentTime > lastTrackedTime) {
        var watchedSince = video.currentTime - lastTrackedTime;
        trackEvent('watch', watchedSince);
        updateWatchHistory(video.currentTime);
        lastTrackedTime = video.currentTime;
      }
    });

    video.addEventListener('ended', function() {
      if (trackingInterval) {
        clearInterval(trackingInterval);
        trackingInterval = null;
      }
      trackEvent('complete', video.duration);
      updateWatchHistory(video.duration);
    });

    document.addEventListener('click', function(e) {
      if (!settingsWrap.contains(e.target)) {
        state.settingsOpen = false;
        settingsMenu.style.display = 'none';
      }
    });

    root.addEventListener('keydown', function(e) {
      if (e.target.tagName === 'INPUT') return;
      switch(e.key.toLowerCase()) {
        case ' ':
        case 'k':
          e.preventDefault();
          if (video.paused) video.play(); else video.pause();
          break;
        case 'arrowleft':
        case 'j':
          e.preventDefault();
          seek(video.currentTime - 10);
          break;
        case 'arrowright':
        case 'l':
          e.preventDefault();
          seek(video.currentTime + 10);
          break;
        case 'arrowup':
          e.preventDefault();
          video.volume = Math.min(1, video.volume + 0.1);
          break;
        case 'arrowdown':
          e.preventDefault();
          video.volume = Math.max(0, video.volume - 0.1);
          break;
        case 'm':
          video.muted = !video.muted;
          break;
        case 'f':
          btnFullscreen.click();
          break;
        case 'p':
          btnPip.click();
          break;
      }
    });

    root.tabIndex = 0;

    var hideTimeout;
    function showControls() {
      controls.classList.remove('lh-controls--hidden');
      clearTimeout(hideTimeout);
      hideTimeout = setTimeout(function() {
        if (!video.paused && !state.settingsOpen) {
          controls.classList.add('lh-controls--hidden');
        }
      }, 3000);
    }

    root.addEventListener('mousemove', showControls);
    root.addEventListener('mouseenter', showControls);
    video.addEventListener('play', function() {
      hideTimeout = setTimeout(function() {
        controls.classList.add('lh-controls--hidden');
      }, 3000);
    });
    video.addEventListener('pause', function() {
      controls.classList.remove('lh-controls--hidden');
      clearTimeout(hideTimeout);
    });

    updatePlayState();
    updateProgress();
    updateVolume();

    if (hls) {
      hls.on(window.Hls.Events.MANIFEST_PARSED, buildSettingsMenu);
      hls.on(window.Hls.Events.LEVEL_SWITCHED, buildSettingsMenu);
      hls.on(window.Hls.Events.AUDIO_TRACK_SWITCHED, buildSettingsMenu);
      hls.on(window.Hls.Events.SUBTITLE_TRACK_SWITCH, buildSettingsMenu);
    }
  }

  async function renderHls(root, m3u8Url) {
    var embed = el(root, '.lh-player__embed');
    var hlsWrap = el(root, '.lh-player__hls');
    var video = el(root, 'video.lh-video');
    if (!embed || !hlsWrap || !video) return;

    embed.style.display = 'none';
    hlsWrap.style.display = '';

    destroyHls(root);

    video.removeAttribute('src');
    video.load();

    if (video.canPlayType('application/vnd.apple.mpegurl')) {
      video.src = m3u8Url;
      createModernControls(root, video, null);
      return;
    }

    await loadScriptOnce((window.lhStreaming && window.lhStreaming.hlsJsUrl) || 'https://cdn.jsdelivr.net/npm/hls.js@latest');

    if (window.Hls && window.Hls.isSupported()) {
      var hls = new window.Hls({
        enableWorker: true,
        lowLatencyMode: false,
      });
      root.__lh_hls = hls;
      hls.loadSource(m3u8Url);
      hls.attachMedia(video);
      createModernControls(root, video, hls);
    } else {
      hlsWrap.innerHTML = '<div class="lh-player__error">HLS not supported in this browser.</div>';
    }
  }

  async function applySource(root, src) {
    if (!src) return;

    var provider = src.provider;
    var value = src.value;
    var brand = src.brand;

    renderBrand(root, brand);

    if (provider === 'bunny_hls') {
      await renderHls(root, value);
      return;
    }

    destroyHls(root);
    renderEmbed(root, provider, value);
  }

  function initPlayer(root) {
    var sel = el(root, 'select.lh-player__source');
    if (!sel) return;

    sel.addEventListener('change', function () {
      applySource(root, parseOpt(sel.value));
    });

    applySource(root, parseOpt(sel.value));
  }

  function initAdminSources() {
    var btn = document.getElementById('lh-streaming-add-source');
    if (!btn || !window.LH_STREAMING_ROW_TPL) return;

    btn.addEventListener('click', function () {
      var tb = document.querySelector('#lh-streaming-sources tbody');
      if (!tb) return;
      var idx = tb.querySelectorAll('tr').length;
      var html = window.LH_STREAMING_ROW_TPL.replace(/__i__/g, String(idx));
      var tmp = document.createElement('tbody');
      tmp.innerHTML = html;
      tb.appendChild(tmp.firstElementChild);
    });
  }

  // Stream Protection Functions
  function initStreamProtection(root) {
    // Prevent right-click context menu
    root.addEventListener('contextmenu', function(e) {
      e.preventDefault();
      showProtectionNotice(root);
      return false;
    });

    // Prevent keyboard shortcuts for saving/downloading
    root.addEventListener('keydown', function(e) {
      // Block Ctrl+S, Ctrl+Shift+S, Ctrl+U (view source)
      if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S' || e.key === 'u' || e.key === 'U')) {
        e.preventDefault();
        showProtectionNotice(root);
        return false;
      }
    });

    // Prevent drag
    root.addEventListener('dragstart', function(e) {
      e.preventDefault();
      return false;
    });
  }

  function showProtectionNotice(root) {
    var notice = root.querySelector('.lh-player__protection-notice');
    if (!notice) {
      notice = document.createElement('div');
      notice.className = 'lh-player__protection-notice';
      notice.textContent = 'Content is protected';
      root.appendChild(notice);
    }
    notice.classList.add('lh-player__protection-notice--visible');
    setTimeout(function() {
      notice.classList.remove('lh-player__protection-notice--visible');
    }, 2000);
  }

  function addWatermark(root) {
    if (root.querySelector('.lh-player__watermark')) return;
    
    var watermark = document.createElement('div');
    watermark.className = 'lh-player__watermark';
    
    // Use site logo if available, otherwise text
    var logo = window.lhStreaming && window.lhStreaming.siteLogo;
    var siteName = window.lhStreaming && window.lhStreaming.siteName || 'LH Streaming';
    
    if (logo) {
      watermark.innerHTML = '<img src="' + logo + '" alt="' + siteName + '">';
    } else {
      watermark.innerHTML = '<span class="lh-player__watermark-text">' + siteName + '</span>';
    }
    
    root.appendChild(watermark);
  }

  function addClickOverlay(root) {
    var stage = root.querySelector('.lh-player__stage');
    var video = root.querySelector('video');
    // Only add overlay for HLS video players, not for YouTube embeds
    if (!stage || !video || stage.querySelector('.lh-player__click-overlay')) return;
    
    var overlay = document.createElement('div');
    overlay.className = 'lh-player__click-overlay';
    
    overlay.addEventListener('click', function() {
      if (video) {
        if (video.paused) video.play();
        else video.pause();
      }
    });
    
    // Double-click for fullscreen
    overlay.addEventListener('dblclick', function() {
      var container = stage;
      if (document.fullscreenElement) {
        document.exitFullscreen();
      } else if (container.requestFullscreen) {
        container.requestFullscreen();
      }
    });
    
    stage.appendChild(overlay);
  }

  function addBigPlayButton(root) {
    var stage = root.querySelector('.lh-player__stage');
    var video = root.querySelector('video');
    // Only add big play button for HLS video players, not for YouTube embeds
    if (!stage || !video || stage.querySelector('.lh-player__big-play')) return;
    
    var bigPlay = document.createElement('button');
    bigPlay.className = 'lh-player__big-play';
    bigPlay.innerHTML = '<svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>';
    bigPlay.title = 'Play';
    
    bigPlay.addEventListener('click', function() {
      video.play();
    });
    
    video.addEventListener('play', function() {
      bigPlay.classList.add('lh-player__big-play--hidden');
    });
    
    video.addEventListener('pause', function() {
      if (video.currentTime > 0 && !video.ended) {
        bigPlay.classList.remove('lh-player__big-play--hidden');
      }
    });
    
    video.addEventListener('ended', function() {
      bigPlay.classList.remove('lh-player__big-play--hidden');
    });
    
    stage.appendChild(bigPlay);
  }

  function initPlayerBranding(root) {
    addWatermark(root);
    addClickOverlay(root);
    addBigPlayButton(root);
    initStreamProtection(root);
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.lh-player').forEach(function(player) {
      initPlayer(player);
      initPlayerBranding(player);
    });
    initAdminSources();
    initContactForm();
  });

  function initContactForm() {
    var form = document.getElementById('lh-contact-form');
    if (!form) return;

    // Character counter for message
    var messageField = document.getElementById('contact-message');
    var charCount = document.getElementById('contact-char-count');
    if (messageField && charCount) {
      messageField.addEventListener('input', function() {
        charCount.textContent = this.value.length;
        if (this.value.length > 4500) {
          charCount.style.color = '#e50914';
        } else {
          charCount.style.color = '#666';
        }
      });
    }

    form.addEventListener('submit', function(e) {
      e.preventDefault();

      var submitBtn = form.querySelector('.lh-contact__submit');
      var submitText = form.querySelector('.lh-contact__submit-text');
      var submitLoading = form.querySelector('.lh-contact__submit-loading');
      var messageDiv = document.getElementById('lh-contact-message');

      // Disable button and show loading
      submitBtn.disabled = true;
      if (submitText) submitText.style.display = 'none';
      if (submitLoading) submitLoading.style.display = 'inline-flex';

      // Collect form data
      var formData = new FormData(form);
      formData.append('action', 'lh_contact_form');

      // Send AJAX request
      fetch(lhStreaming.ajaxUrl, {
        method: 'POST',
        body: formData
      })
      .then(function(response) { return response.json(); })
      .then(function(data) {
        messageDiv.style.display = 'block';
        if (data.success) {
          messageDiv.className = 'lh-contact__message lh-contact__message--success';
          messageDiv.textContent = data.data.message;
          form.reset();
        } else {
          messageDiv.className = 'lh-contact__message lh-contact__message--error';
          messageDiv.textContent = data.data.message || 'An error occurred.';
        }
      })
      .catch(function() {
        messageDiv.style.display = 'block';
        messageDiv.className = 'lh-contact__message lh-contact__message--error';
        messageDiv.textContent = 'Network error. Please try again.';
      })
      .finally(function() {
        // Re-enable button
        submitBtn.disabled = false;
        if (submitText) submitText.style.display = 'inline';
        if (submitLoading) submitLoading.style.display = 'none';
      });
    });
  }
})();

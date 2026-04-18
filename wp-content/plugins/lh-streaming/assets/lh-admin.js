(function($) {
  'use strict';

  var tmdbImageBase = 'https://image.tmdb.org/t/p/w92';

  function searchTMDB() {
    var query = $('#lh-tmdb-search').val().trim();
    if (!query) return;

    var $results = $('#lh-tmdb-results');
    $results.html('<p>Searching...</p>');

    $.post(LHAdmin.ajaxurl, {
      action: 'lh_tmdb_search',
      nonce: LHAdmin.nonce,
      query: query
    }, function(res) {
      if (!res.success) {
        $results.html('<p style="color:red">' + (res.data || 'Error') + '</p>');
        return;
      }

      if (!res.data.results || res.data.results.length === 0) {
        $results.html('<p>No results found.</p>');
        return;
      }

      var html = '<table class="widefat striped"><tbody>';
      res.data.results.forEach(function(movie) {
        var poster = movie.poster_path ? tmdbImageBase + movie.poster_path : '';
        var year = movie.release_date ? movie.release_date.substring(0, 4) : '?';
        html += '<tr data-tmdb-id="' + movie.id + '" style="cursor:pointer">';
        html += '<td style="width:60px">';
        if (poster) {
          html += '<img src="' + poster + '" style="width:50px;border-radius:4px" />';
        }
        html += '</td>';
        html += '<td><strong>' + escapeHtml(movie.title) + '</strong> (' + year + ')<br><small>' + escapeHtml((movie.overview || '').substring(0, 100)) + '...</small></td>';
        html += '<td style="width:80px"><button type="button" class="button button-small lh-tmdb-select">Select</button></td>';
        html += '</tr>';
      });
      html += '</tbody></table>';
      $results.html(html);
    });
  }

  function selectMovie(tmdbId) {
    var postId = $('#post_ID').val() || 0;

    $.post(LHAdmin.ajaxurl, {
      action: 'lh_tmdb_get',
      nonce: LHAdmin.nonce,
      tmdb_id: tmdbId,
      post_id: postId
    }, function(res) {
      if (!res.success) {
        alert(res.data || 'Error fetching movie data');
        return;
      }

      var data = res.data;
      $('#lh-tmdb-id').val(data.id);

      var year = data.release_date ? data.release_date.substring(0, 4) : '';
      var html = '<strong>Selected:</strong> ' + escapeHtml(data.title) + ' (' + year + ')';
      html += '<br><small>TMDB ID: ' + data.id + '</small>';
      html += '<br><small>Director: ' + escapeHtml(data.director || 'N/A') + '</small>';
      html += '<br><small>Genres: ' + escapeHtml(data.genres.join(', ') || 'N/A') + '</small>';
      html += '<br><button type="button" class="button button-primary" id="lh-tmdb-apply" style="margin-top:8px">Apply Data to Post</button>';

      $('#lh-tmdb-selected').html(html).show();
      $('#lh-tmdb-results').empty();

      window.lhTmdbData = data;
    });
  }

  function applyTMDBData() {
    var data = window.lhTmdbData;
    if (!data) {
      alert('No TMDB data loaded');
      return;
    }

    if (data.title && $('#title').length) {
      $('#title').val(data.title);
    }

    if (data.overview) {
      if (typeof tinymce !== 'undefined' && tinymce.get('content')) {
        tinymce.get('content').setContent(data.overview);
      } else if ($('#content').length) {
        $('#content').val(data.overview);
      }
    }

    if (data.poster_path) {
      var posterUrl = 'https://image.tmdb.org/t/p/w500' + data.poster_path;
      alert('Poster URL (copy to set as featured image):\n' + posterUrl);
    }

    if (data.genres && data.genres.length > 0) {
      data.genres.forEach(function(genre) {
        var $checkbox = $('#lh_genrechecklist input[value="' + genre + '"]');
        if ($checkbox.length) {
          $checkbox.prop('checked', true);
        }
      });
    }

    alert('TMDB data applied!\n\nTitle: ' + data.title + '\nYear: ' + (data.release_date || '').substring(0, 4) + '\nDirector: ' + data.director + '\nRuntime: ' + data.runtime + ' min\n\nPoster URL copied to clipboard (if supported).');

    if (navigator.clipboard && data.poster_path) {
      navigator.clipboard.writeText('https://image.tmdb.org/t/p/original' + data.poster_path);
    }
  }

  function escapeHtml(text) {
    if (!text) return '';
    var div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
  }

  $(document).ready(function() {
    $('#lh-tmdb-search-btn').on('click', searchTMDB);

    $('#lh-tmdb-search').on('keypress', function(e) {
      if (e.which === 13) {
        e.preventDefault();
        searchTMDB();
      }
    });

    $(document).on('click', '.lh-tmdb-select', function() {
      var tmdbId = $(this).closest('tr').data('tmdb-id');
      selectMovie(tmdbId);
    });

    $(document).on('click', '#lh-tmdb-apply', function() {
      applyTMDBData();
    });

    // Add Source button functionality
    $('#lh-streaming-add-source').on('click', function() {
      var $tbody = $('#lh-streaming-sources tbody');
      if (!$tbody.length || !window.LH_STREAMING_ROW_TPL) return;
      
      var idx = $tbody.find('tr').length;
      var html = window.LH_STREAMING_ROW_TPL.replace(/__i__/g, String(idx));
      $tbody.append(html);
    });
  });

})(jQuery);

/**
 * Kitgenix Affiliate Link Manager – block editor link picker.
 *
 * Registers an "Affiliate link" rich-text format. Its toolbar button opens a
 * searchable list of saved affiliate links; choosing one wraps the selected
 * text (or inserts the link name when nothing is selected) in an anchor that
 * points at the link's branded short URL, with the link's rel value applied.
 */
(function (wp, config) {
  'use strict';

  if (!wp || !wp.richText || !wp.element || !config) return;

  var el = wp.element.createElement;
  var Fragment = wp.element.Fragment;
  var useState = wp.element.useState;
  var useEffect = wp.element.useEffect;
  var __ = wp.i18n.__;
  var richText = wp.richText;
  var blockEditor = wp.blockEditor;
  var components = wp.components;
  var apiFetch = wp.apiFetch;
  var addQueryArgs = wp.url.addQueryArgs;

  var FORMAT_NAME = config.formatName;
  var SearchField = components.SearchControl || components.TextControl;

  function buildRel(rel, newTab) {
    var parts = String(rel || 'nofollow sponsored').split(/\s+/).filter(Boolean);
    if (newTab && parts.indexOf('noopener') === -1) parts.push('noopener');
    return parts.join(' ');
  }

  function stateLabel(state) {
    switch (state) {
      case 'disabled': return __('Disabled', 'kitgenix-affiliate-link-manager');
      case 'scheduled': return __('Scheduled', 'kitgenix-affiliate-link-manager');
      case 'expired': return __('Expired', 'kitgenix-affiliate-link-manager');
      default: return '';
    }
  }

  function PickerModal(props) {
    var searchState = useState('');
    var search = searchState[0];
    var setSearch = searchState[1];
    var resultsState = useState([]);
    var results = resultsState[0];
    var setResults = resultsState[1];
    var loadingState = useState(true);
    var loading = loadingState[0];
    var setLoading = loadingState[1];
    var errorState = useState('');
    var error = errorState[0];
    var setError = errorState[1];
    var newTabState = useState(props.initialNewTab);
    var newTab = newTabState[0];
    var setNewTab = newTabState[1];

    // Debounced search; stale responses are ignored once the query changes.
    useEffect(function () {
      var cancelled = false;
      setLoading(true);
      var timer = setTimeout(function () {
        apiFetch({ path: addQueryArgs(config.restPath, { search: search }) })
          .then(function (response) {
            if (cancelled) return;
            setResults(response && Array.isArray(response.items) ? response.items : []);
            setError('');
          })
          .catch(function (err) {
            if (cancelled) return;
            setResults([]);
            setError((err && err.message) || __('Could not load affiliate links.', 'kitgenix-affiliate-link-manager'));
          })
          .then(function () {
            if (!cancelled) setLoading(false);
          });
      }, search ? 250 : 0);

      return function () {
        cancelled = true;
        clearTimeout(timer);
      };
    }, [search]);

    var body;
    if (error) {
      body = el(components.Notice, { status: 'error', isDismissible: false }, error);
    } else if (loading && !results.length) {
      body = el('div', { className: 'kitgenix-affiliate-picker__status' }, el(components.Spinner));
    } else if (!results.length) {
      body = el('p', { className: 'kitgenix-affiliate-picker__status' },
        search ? __('No affiliate links match your search.', 'kitgenix-affiliate-link-manager') : __('No affiliate links have been created yet.', 'kitgenix-affiliate-link-manager'));
    } else {
      body = el('ul', { className: 'kitgenix-affiliate-picker__results', role: 'list' },
        results.map(function (item) {
          var badge = stateLabel(item.redirect_state);
          return el('li', { key: item.id },
            el('button', {
              type: 'button',
              className: 'kitgenix-affiliate-picker__result' + (String(item.id) === props.activeLinkId ? ' is-current' : ''),
              onClick: function () { props.onSelect(item, newTab); }
            },
              el('span', { className: 'kitgenix-affiliate-picker__title' },
                item.title,
                badge ? el('span', { className: 'kitgenix-affiliate-picker__badge' }, badge) : null,
                item.group_name ? el('span', { className: 'kitgenix-affiliate-picker__group' }, item.group_name) : null
              ),
              el('span', { className: 'kitgenix-affiliate-picker__url' }, item.short_url)
            )
          );
        })
      );
    }

    return el(components.Modal, {
      title: __('Insert affiliate link', 'kitgenix-affiliate-link-manager'),
      onRequestClose: props.onClose,
      className: 'kitgenix-affiliate-picker'
    },
      el(SearchField, {
        label: __('Search affiliate links', 'kitgenix-affiliate-link-manager'),
        placeholder: __('Search by name or slug…', 'kitgenix-affiliate-link-manager'),
        value: search,
        onChange: function (next) { setSearch(next || ''); },
        autoFocus: true,
        __nextHasNoMarginBottom: true
      }),
      el('div', { className: 'kitgenix-affiliate-picker__body', 'aria-live': 'polite', 'aria-busy': loading ? 'true' : 'false' }, body),
      el(components.ToggleControl, {
        label: __('Open in new tab', 'kitgenix-affiliate-link-manager'),
        checked: newTab,
        onChange: setNewTab,
        __nextHasNoMarginBottom: true
      }),
      el('div', { className: 'kitgenix-affiliate-picker__footer' },
        config.manageUrl ? el(components.ExternalLink, { href: config.manageUrl }, __('Manage affiliate links', 'kitgenix-affiliate-link-manager')) : el('span'),
        props.isActive ? el(components.Button, { variant: 'tertiary', isDestructive: true, onClick: props.onRemove }, __('Remove affiliate link', 'kitgenix-affiliate-link-manager')) : null
      )
    );
  }

  function Edit(props) {
    var openState = useState(false);
    var isOpen = openState[0];
    var setOpen = openState[1];
    var active = props.isActive ? (props.activeAttributes || {}) : {};

    function close() {
      setOpen(false);
      if (typeof props.onFocus === 'function') props.onFocus();
    }

    function select(item, newTab) {
      var attributes = {
        url: item.short_url,
        rel: buildRel(item.rel, newTab),
        linkId: String(item.id)
      };
      if (newTab) attributes.target = '_blank';

      var format = { type: FORMAT_NAME, attributes: attributes };
      var value = props.value;
      var next;

      if (richText.isCollapsed(value) && !props.isActive) {
        // Nothing selected: insert the link name as the anchor text.
        var text = item.title || item.short_url;
        next = richText.insert(value, richText.applyFormat(richText.create({ text: text }), format, 0, text.length));
      } else {
        // Avoid nesting anchors when the selection already carries a core link.
        next = richText.applyFormat(richText.removeFormat(value, 'core/link'), format);
      }

      props.onChange(next);
      close();
    }

    function remove() {
      props.onChange(richText.removeFormat(props.value, FORMAT_NAME));
      close();
    }

    return el(Fragment, null,
      el(blockEditor.RichTextToolbarButton, {
        icon: 'money-alt',
        title: __('Affiliate link', 'kitgenix-affiliate-link-manager'),
        onClick: function () { setOpen(true); },
        isActive: props.isActive
      }),
      isOpen ? el(PickerModal, {
        isActive: props.isActive,
        activeLinkId: active.linkId || '',
        initialNewTab: active.target === '_blank',
        onSelect: select,
        onRemove: remove,
        onClose: close
      }) : null
    );
  }

  richText.registerFormatType(FORMAT_NAME, {
    title: __('Affiliate link', 'kitgenix-affiliate-link-manager'),
    tagName: 'a',
    className: 'kitgenix-affiliate-link',
    attributes: {
      url: 'href',
      rel: 'rel',
      target: 'target',
      linkId: 'data-kitgenix-link-id'
    },
    edit: Edit
  });
})(window.wp, window.kitgenixAffiliatePicker);

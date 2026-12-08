/**
 * Kitgenix Affiliate Link Manager – product box, comparison table and disclosure blocks.
 *
 * All three are dynamic blocks rendered in PHP (save returns null), so the editor preview
 * uses ServerSideRender and the stored markup is only the block comment with attributes.
 */
(function (wp) {
  'use strict';

  if (!wp || !wp.blocks || !wp.element || !wp.components) return;

  var el = wp.element.createElement;
  var Fragment = wp.element.Fragment;
  var useState = wp.element.useState;
  var useEffect = wp.element.useEffect;
  var __ = wp.i18n.__;
  var registerBlockType = wp.blocks.registerBlockType;
  var be = wp.blockEditor || wp.editor;
  var InspectorControls = be.InspectorControls;
  var useBlockProps = be.useBlockProps;
  var c = wp.components;
  var ServerSideRender = wp.serverSideRender;
  var apiFetch = wp.apiFetch;

  var PICKER_PATH = '/kitgenix-affiliate-link-manager/v1/links/picker';
  var SearchField = c.SearchControl || c.TextControl;

  function useLinkSearch(search) {
    var state = useState({ loading: true, items: [], error: '' });
    var setState = state[1];

    useEffect(function () {
      var cancelled = false;
      setState(function (prev) { return { loading: true, items: prev.items, error: '' }; });
      var timer = setTimeout(function () {
        apiFetch({ path: PICKER_PATH + '?search=' + encodeURIComponent(search || '') })
          .then(function (response) {
            if (!cancelled) setState({ loading: false, items: (response && response.items) || [], error: '' });
          })
          .catch(function (err) {
            if (!cancelled) setState({ loading: false, items: [], error: (err && err.message) || __('Could not load affiliate links.', 'kitgenix-affiliate-link-manager') });
          });
      }, search ? 250 : 0);
      return function () { cancelled = true; clearTimeout(timer); };
    }, [search]);

    return state[0];
  }

  function LinkPicker(props) {
    var searchState = useState('');
    var result = useLinkSearch(searchState[0]);
    var selected = props.selected || [];

    return el('div', { className: 'kitgenix-aff-block-picker' },
      el(SearchField, {
        label: props.label || __('Search affiliate links', 'kitgenix-affiliate-link-manager'),
        value: searchState[0],
        onChange: searchState[1],
        __nextHasNoMarginBottom: true
      }),
      result.loading ? el(c.Spinner, null) : null,
      result.error ? el('p', { className: 'components-base-control__help' }, result.error) : null,
      !result.loading && !result.error && result.items.length === 0
        ? el('p', { className: 'components-base-control__help' }, __('No affiliate links found.', 'kitgenix-affiliate-link-manager'))
        : null,
      el('ul', { className: 'kitgenix-aff-block-picker__list', style: { maxHeight: '220px', overflowY: 'auto', margin: '8px 0', padding: 0, listStyle: 'none' } },
        result.items.map(function (item) {
          var isSelected = selected.indexOf(item.id) !== -1;
          return el('li', { key: item.id, style: { margin: '0 0 4px' } },
            el(c.Button, {
              variant: isSelected ? 'primary' : 'secondary',
              onClick: function () { props.onPick(item); },
              style: { width: '100%', justifyContent: 'space-between', height: 'auto', minHeight: '32px', whiteSpace: 'normal', textAlign: 'left' }
            },
              el('span', null, item.title),
              el('small', { style: { opacity: 0.75, marginLeft: '8px' } },
                item.has_product ? __('Product details', 'kitgenix-affiliate-link-manager') : __('No product details', 'kitgenix-affiliate-link-manager'))
            )
          );
        })
      )
    );
  }

  function Preview(props) {
    return el(ServerSideRender, {
      block: props.block,
      attributes: props.attributes,
      EmptyResponsePlaceholder: function () {
        return el(c.Placeholder, { label: props.title, instructions: __('Nothing to show yet.', 'kitgenix-affiliate-link-manager') });
      }
    });
  }

  // Product box -------------------------------------------------------------

  registerBlockType('kitgenix-affiliate/product-box', {
    apiVersion: 2,
    title: __('Affiliate product box', 'kitgenix-affiliate-link-manager'),
    description: __('Show a saved affiliate link as a product card with image, rating, pros/cons, price and a button.', 'kitgenix-affiliate-link-manager'),
    category: 'widgets',
    icon: 'products',
    keywords: [__('affiliate', 'kitgenix-affiliate-link-manager'), __('product', 'kitgenix-affiliate-link-manager'), __('review', 'kitgenix-affiliate-link-manager')],
    supports: { html: false },
    attributes: {
      linkId: { type: 'number', default: 0 },
      buttonText: { type: 'string', default: '' },
      showImage: { type: 'boolean', default: true },
      showProsCons: { type: 'boolean', default: true }
    },
    edit: function (props) {
      var a = props.attributes;
      var blockProps = useBlockProps();
      var picker = el(LinkPicker, {
        selected: a.linkId ? [a.linkId] : [],
        onPick: function (item) { props.setAttributes({ linkId: item.id }); }
      });

      return el('div', blockProps,
        el(InspectorControls, null,
          el(c.PanelBody, { title: __('Affiliate link', 'kitgenix-affiliate-link-manager'), initialOpen: true }, picker),
          el(c.PanelBody, { title: __('Display', 'kitgenix-affiliate-link-manager'), initialOpen: true },
            el(c.TextControl, {
              label: __('Button text', 'kitgenix-affiliate-link-manager'),
              help: __('Leave empty to use the text saved on the link.', 'kitgenix-affiliate-link-manager'),
              value: a.buttonText,
              onChange: function (v) { props.setAttributes({ buttonText: v }); },
              __nextHasNoMarginBottom: true
            }),
            el(c.ToggleControl, {
              label: __('Show image', 'kitgenix-affiliate-link-manager'),
              checked: !!a.showImage,
              onChange: function (v) { props.setAttributes({ showImage: v }); },
              __nextHasNoMarginBottom: true
            }),
            el(c.ToggleControl, {
              label: __('Show pros and cons', 'kitgenix-affiliate-link-manager'),
              checked: !!a.showProsCons,
              onChange: function (v) { props.setAttributes({ showProsCons: v }); },
              __nextHasNoMarginBottom: true
            })
          )
        ),
        a.linkId
          ? el(Preview, { block: 'kitgenix-affiliate/product-box', attributes: a, title: __('Affiliate product box', 'kitgenix-affiliate-link-manager') })
          : el(c.Placeholder, { icon: 'products', label: __('Affiliate product box', 'kitgenix-affiliate-link-manager'), instructions: __('Choose the affiliate link to feature.', 'kitgenix-affiliate-link-manager') }, picker)
      );
    },
    save: function () { return null; }
  });

  // Comparison table --------------------------------------------------------

  registerBlockType('kitgenix-affiliate/comparison-table', {
    apiVersion: 2,
    title: __('Affiliate comparison table', 'kitgenix-affiliate-link-manager'),
    description: __('Compare up to six saved affiliate links side by side using their product details.', 'kitgenix-affiliate-link-manager'),
    category: 'widgets',
    icon: 'editor-table',
    keywords: [__('affiliate', 'kitgenix-affiliate-link-manager'), __('compare', 'kitgenix-affiliate-link-manager'), __('table', 'kitgenix-affiliate-link-manager')],
    supports: { html: false },
    attributes: {
      linkIds: { type: 'array', default: [], items: { type: 'number' } },
      highlightId: { type: 'number', default: 0 }
    },
    edit: function (props) {
      var a = props.attributes;
      var ids = Array.isArray(a.linkIds) ? a.linkIds : [];
      var titlesState = useState({});
      var titles = titlesState[0];
      var blockProps = useBlockProps();

      function toggle(item) {
        var next = ids.slice();
        var pos = next.indexOf(item.id);
        var map = Object.assign({}, titles);
        map[item.id] = item.title;
        titlesState[1](map);
        if (pos === -1) {
          if (next.length >= 6) return;
          next.push(item.id);
        } else {
          next.splice(pos, 1);
        }
        props.setAttributes({ linkIds: next, highlightId: next.indexOf(a.highlightId) === -1 ? 0 : a.highlightId });
      }

      function move(index, delta) {
        var next = ids.slice();
        var target = index + delta;
        if (target < 0 || target >= next.length) return;
        var tmp = next[index];
        next[index] = next[target];
        next[target] = tmp;
        props.setAttributes({ linkIds: next });
      }

      var options = [{ label: __('None', 'kitgenix-affiliate-link-manager'), value: 0 }].concat(ids.map(function (id) {
        return { label: titles[id] || ('#' + id), value: id };
      }));

      var picker = el(LinkPicker, { selected: ids, onPick: toggle, label: __('Add or remove links (up to 6)', 'kitgenix-affiliate-link-manager') });

      return el('div', blockProps,
        el(InspectorControls, null,
          el(c.PanelBody, { title: __('Products', 'kitgenix-affiliate-link-manager'), initialOpen: true },
            picker,
            ids.length ? el('ol', { style: { paddingLeft: '18px' } }, ids.map(function (id, index) {
              return el('li', { key: id, style: { marginBottom: '4px' } },
                el('span', null, titles[id] || ('#' + id) + ' '),
                el(c.Button, { size: 'small', icon: 'arrow-up-alt2', label: __('Move up', 'kitgenix-affiliate-link-manager'), onClick: function () { move(index, -1); }, disabled: index === 0 }),
                el(c.Button, { size: 'small', icon: 'arrow-down-alt2', label: __('Move down', 'kitgenix-affiliate-link-manager'), onClick: function () { move(index, 1); }, disabled: index === ids.length - 1 })
              );
            })) : null,
            el(c.SelectControl, {
              label: __('Highlight as top pick', 'kitgenix-affiliate-link-manager'),
              value: a.highlightId,
              options: options,
              onChange: function (v) { props.setAttributes({ highlightId: parseInt(v, 10) || 0 }); },
              __nextHasNoMarginBottom: true
            })
          )
        ),
        ids.length
          ? el(Preview, { block: 'kitgenix-affiliate/comparison-table', attributes: a, title: __('Affiliate comparison table', 'kitgenix-affiliate-link-manager') })
          : el(c.Placeholder, { icon: 'editor-table', label: __('Affiliate comparison table', 'kitgenix-affiliate-link-manager'), instructions: __('Choose two or more affiliate links to compare. Their product details (specs, rating, price) fill the table.', 'kitgenix-affiliate-link-manager') }, picker)
      );
    },
    save: function () { return null; }
  });

  // Disclosure --------------------------------------------------------------

  registerBlockType('kitgenix-affiliate/disclosure', {
    apiVersion: 2,
    title: __('Affiliate disclosure', 'kitgenix-affiliate-link-manager'),
    description: __('Place your affiliate disclosure exactly where you want it. Posts with this block are skipped by automatic insertion.', 'kitgenix-affiliate-link-manager'),
    category: 'widgets',
    icon: 'info-outline',
    keywords: [__('affiliate', 'kitgenix-affiliate-link-manager'), __('disclosure', 'kitgenix-affiliate-link-manager'), 'FTC'],
    supports: { html: false, multiple: false },
    attributes: {
      variant: { type: 'string', default: '' }
    },
    edit: function (props) {
      var blockProps = useBlockProps();
      return el(Fragment, null,
        el(InspectorControls, null,
          el(c.PanelBody, { title: __('Style', 'kitgenix-affiliate-link-manager'), initialOpen: true },
            el(c.SelectControl, {
              label: __('Style', 'kitgenix-affiliate-link-manager'),
              value: props.attributes.variant,
              options: [
                { label: __('Use the default from settings', 'kitgenix-affiliate-link-manager'), value: '' },
                { label: __('Box', 'kitgenix-affiliate-link-manager'), value: 'box' },
                { label: __('Plain text', 'kitgenix-affiliate-link-manager'), value: 'plain' },
                { label: __('Italic note', 'kitgenix-affiliate-link-manager'), value: 'italic' }
              ],
              onChange: function (v) { props.setAttributes({ variant: v }); },
              __nextHasNoMarginBottom: true
            })
          )
        ),
        el('div', blockProps,
          el(Preview, { block: 'kitgenix-affiliate/disclosure', attributes: props.attributes, title: __('Affiliate disclosure', 'kitgenix-affiliate-link-manager') })
        )
      );
    },
    save: function () { return null; }
  });
})(window.wp);

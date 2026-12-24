/**
 * @file
 * Contains views_ajax_history.js.
 */

(function ($, Drupal, drupalSettings) {
  // Only run once. If an AJAX response loads this script again, overriding
  // again would make the overrides call themselves.
  if (Drupal.ViewsAjaxHistory && Drupal.ViewsAjaxHistory.beforeSubmit) {
    return;
  }

  // Need to keep this to check if there are extra parameters in the original URL.
  const original = {
    path: `${window.location.protocol}//${window.location.hostname}${
      window.location.port ? `:${window.location.port}` : ''
    }${window.location.pathname}`,
    // @TODO integrate #1359798 without breaking history.js
    query: window.location.search || '',
  };

  // The URL, without fragment, and history state the view currently shows.
  const current = {
    url: window.location.href.split('#')[0],
    state: null,
  };

  window.onpageshow = (event) => {
    if (event.persisted) {
      window.location.reload();
    }
  };

  Drupal.ViewsAjaxHistory = Drupal.ViewsAjaxHistory || {};

  /**
   * Keys that identify the view in a Views AJAX request.
   *
   * A query param with one of these names belongs to the page, not the view,
   * so it must not replace the view's own value.
   */
  const viewKeys = [
    'view_name',
    'view_display_id',
    'view_args',
    'view_path',
    'view_base_path',
    'view_dom_id',
    'pager_element',
  ];

  /**
   * Returns the view key a query param name refers to, if any.
   *
   * The array form of a key, such as view_args[] or view_args[0], counts too.
   *
   * @param {string} name
   *   The query param name.
   *
   * @return {string|undefined}
   *   The view key, or undefined if the name is not one.
   */
  const viewKeyOf = (name) => {
    // PHP reads spaces, dots and an unclosed "[" in a param name as "_".
    const key = name
      .trimStart()
      .replace(/\[.*\].*$/, '')
      .replace(/[ .[]/g, '_');
    return viewKeys.includes(key) ? key : undefined;
  };

  /**
   * Returns a copy of a query without the params named like a view key.
   *
   * @param {object} query
   *   The query arguments, keyed by name.
   *
   * @return {object}
   *   The query arguments that are not view keys.
   */
  const withoutViewKeys = (query) => {
    const result = {};
    Object.keys(query || {}).forEach((name) => {
      if (!viewKeyOf(name)) {
        result[name] = query[name];
      }
    });
    return result;
  };

  /**
   * Keep the original beforeSubmit method to use it later.
   */
  Drupal.ViewsAjaxHistory.beforeSubmit = Drupal.Ajax.prototype.beforeSubmit;

  /**
   * Keep the original beforeSerialize method to use it later.
   */
  Drupal.ViewsAjaxHistory.beforeSerialize =
    Drupal.Ajax.prototype.beforeSerialize;

  /**
   * Keep the original beforeSend method to use it later.
   */
  Drupal.ViewsAjaxHistory.beforeSend = Drupal.Ajax.prototype.beforeSend;

  /**
   * Returns the view's DOM id on the current page.
   *
   * Views gives a view a new DOM id on every page load, so history entries
   * from before a reload can hold a stale one.
   *
   * @param {object} data
   *   The view's AJAX data, with view_dom_id, view_name and view_display_id.
   *
   * @return {string}
   *   The view's DOM id on the current page.
   */
  const currentViewDomId = (data) => {
    let domId = data.view_dom_id;
    if (!document.querySelector(`.js-view-dom-id-${domId}`)) {
      $.each(drupalSettings.views.ajaxViews, (key, viewSettings) => {
        if (
          viewSettings.view_name === data.view_name &&
          viewSettings.view_display_id === data.view_display_id
        ) {
          domId = viewSettings.view_dom_id;
          return false;
        }
      });
    }
    return domId;
  };

  Drupal.behaviors.viewsAjaxHistory = {
    attach(context, settings) {
      // Init the current page too, because the first loaded pager element do
      // not have loadable history and will not work the back button.
      if (once('views-ajax-history-first-page-load', 'body').length) {
        settings.viewsAjaxHistory.onloadPageItem =
          settings.viewsAjaxHistory.renderPageItem;
        // Recover the last interacted view from history after a reload.
        const historyView = window.history.state && window.history.state.data;
        if (
          !settings.viewsAjaxHistory.lastViewDomID &&
          historyView &&
          historyView.view_dom_id
        ) {
          settings.viewsAjaxHistory.lastViewDomID =
            currentViewDomId(historyView);
        }
        // Default to the first view if no interaction has been recorded.
        const initialViewKeys = Object.keys(
          settings.viewsAjaxHistory.initialExposedInput || {},
        );
        if (
          !settings.viewsAjaxHistory.lastViewDomID &&
          initialViewKeys.length
        ) {
          settings.viewsAjaxHistory.lastViewDomID = initialViewKeys[0].replace(
            'views_dom_id:',
            '',
          );
        }
      }
    },
  };

  /**
   * Modification of Drupal.Views.parseQueryString() to allow extracting multi-values fields.
   *
   * @param {string} query
   *   String, either a full url or just the query string.
   * @param {boolean} preserveEmptyValues
   *   Whether to keep empty values when restoring filters from history.
   *
   * @return {object}
   *   The query arguments, keyed by name.
   */
  const parseQueryString = (query, preserveEmptyValues = false) => {
    const args = {};
    // The fragment is not part of the query.
    let [queryString] = query.split('#');
    const pos = queryString.indexOf('?');
    if (pos !== -1) {
      queryString = queryString.substring(pos + 1);
    }
    queryString.split('&').forEach((pairString) => {
      const pair = pairString.split('=');
      // Ignore the 'q' path argument, if present.
      if (
        pair[0] !== 'q' &&
        (pair[1] || (preserveEmptyValues && pair[1] === ''))
      ) {
        const key = decodeURIComponent(pair[0].replace(/\+/g, ' '));
        const value = decodeURIComponent(pair[1].replace(/\+/g, ' '));
        // Field name ends with [], it's multi-values.
        if (/\[\]$/.test(key)) {
          if (!(key in args)) {
            args[key] = [value];
          }
          // Don't duplicate values.
          else if (!$.inArray(value, args[key]) !== -1) {
            args[key].push(value);
          }
        } else {
          args[key] = value;
        }
      }
    });
    return args;
  };

  /**
   * Build a query string from query arguments.
   *
   * Multi-value arguments already have the [] suffix in their name, so each
   * of their values is added under that name.
   *
   * @param {object} query
   *   The query arguments, keyed by name.
   *
   * @return {string}
   *   The query string, without the leading "?".
   */
  const buildQueryString = (query) => {
    const params = new URLSearchParams();
    Object.keys(query).forEach((name) => {
      [].concat(query[name]).forEach((value) => {
        params.append(name, value ?? '');
      });
    });
    return params.toString();
  };

  /**
   * Encode a query component the way Drupal encodes one server side.
   *
   * Drupal builds query strings with UrlHelper::buildQuery(), which uses
   * rawurlencode() so that the result is a valid RFC 3986 URL. JavaScript's
   * encodeURIComponent() is close but not equal: it leaves ! ' ( ) * as
   * literal characters, so a value that Views renders as %27 comes back out
   * of this module as an apostrophe. Escaping those five is enough for the
   * two to agree exactly; ~ is unreserved in RFC 3986 and neither escapes it.
   *
   * @param {string} component
   *   String to encode.
   *
   * @return {string}
   *   The encoded string.
   */
  const encodeQueryComponent = (component) =>
    encodeURIComponent(component).replace(
      /[!'()*]/g,
      (character) => `%${character.charCodeAt(0).toString(16).toUpperCase()}`,
    );

  /**
   * Encode a query value, keeping slashes readable as Drupal does.
   *
   * @param {string} value
   *   String to encode.
   *
   * @return {string}
   *   The encoded string.
   */
  const encodeQueryValue = (value) =>
    encodeQueryComponent(value).replace(/%2F/g, '/');

  /**
   * Decode a value that may already be percent-encoded.
   *
   * A "+" is kept as is: it only means a space in form encoding, and values
   * here are not form encoded, so a literal "+" typed by the user must stay.
   *
   * @param {string|Array} value
   *   The value, or values, to decode.
   *
   * @return {string|Array}
   *   The decoded value, or values.
   */
  const decodeValue = (value) => {
    if (Array.isArray(value)) {
      return value.map(decodeValue);
    }
    try {
      return decodeURIComponent(String(value));
    } catch (e) {
      return value;
    }
  };

  /**
   * Strip views values and duplicates from URL.
   *
   * @param {string} url
   *   String with the full URL to clean up.
   * @param {object} viewArgs
   *   Object containing field values from views.
   *
   * @return {string}
   *   String URL with views values and reduced duplicates.
   */
  const cleanURL = (url, viewArgs) => {
    const args = 'reset' in viewArgs ? {} : parseQueryString(url);
    const query = [];

    // Filter out excluded arguments configured in the display extender.
    if (
      drupalSettings.viewsAjaxHistory &&
      drupalSettings.viewsAjaxHistory.excludeArgs &&
      !$.isEmptyObject(drupalSettings.viewsAjaxHistory.excludeArgs)
    ) {
      $.each(
        drupalSettings.viewsAjaxHistory.excludeArgs,
        (index, pathToExclude) => {
          Object.keys(args).forEach((key) => {
            if (key.startsWith(pathToExclude)) {
              delete args[key];
            }
          });
        },
      );
    }

    $.each(args, (name, value) => {
      // Use values from viewArgs if they exists.
      // Decode in case it was already encoded, to avoid double-encoding.
      const argValue = name in viewArgs ? decodeValue(viewArgs[name]) : value;
      if (Array.isArray(argValue)) {
        query.push(
          ...$.uniqueSort(argValue).map(
            (sub) => `${encodeQueryComponent(name)}=${encodeQueryValue(sub)}`,
          ),
        );
      } else {
        query.push(
          `${encodeQueryComponent(name)}=${encodeQueryValue(argValue)}`,
        );
      }
    });

    // Keep any fragment after the query, where it belongs.
    const [path] = window.location.href.split(/[?#]/);
    return (
      path + (query.length ? `?${query.join('&')}` : '') + window.location.hash
    );
  };

  /**
   * Remove the functions from the state. They can't been pushed into the history.
   *
   * @param {object} state
   *  Object containing the state to be cleaned.
   *
   * @return {object}
   *  Object that has been cleaned up.
   */
  const cleanStateForHistory = (state) => {
    const stateWithNoFunctions = {};
    Object.keys(state).forEach((key) => {
      if (typeof state[key] !== 'function') {
        stateWithNoFunctions[key] = state[key];
      }
    });
    return stateWithNoFunctions;
  };

  /**
   * Parse a URL query string.
   *
   * @param {string} queryString
   *   String containing the query to parse.
   *
   * @return {object}
   *   The raw query values, keyed by name.
   */
  const parseQuery = (queryString) => {
    const query = {};
    queryString.split('&').forEach((pairString) => {
      const [name, value] = pairString.split('=');
      query[name] = value;
    });
    return query;
  };

  /**
   * Make an AJAX request to update the view when navigating back and forth.
   */
  const loadView = () => {
    let options;

    // Only the fragment changed, so the view is already up to date. Copy its
    // state onto a new fragment entry so going back to it restores the view.
    const [url] = window.location.href.split('#');
    if (url === current.url) {
      if (window.history.state === null && current.state !== null) {
        window.history.replaceState(
          current.state,
          document.title,
          window.location.href,
        );
      }
      return;
    }
    current.url = url;
    current.state = window.history.state;

    // This should be the first loaded page, so init the options object.
    if (window.history.state === null) {
      const viewsAjaxSettingsKey = `views_dom_id:${drupalSettings.viewsAjaxHistory.lastViewDomID}`;
      if (drupalSettings.views.ajaxViews.hasOwnProperty(viewsAjaxSettingsKey)) {
        let viewsAjaxSettings =
          drupalSettings.views.ajaxViews[viewsAjaxSettingsKey];
        if (window.location.search === original.query) {
          const initialExposedInput =
            drupalSettings.viewsAjaxHistory.initialExposedInput[
              viewsAjaxSettingsKey
            ];
          // The initial exposed input is the whole query of the page.
          $.extend(viewsAjaxSettings, withoutViewKeys(initialExposedInput));
          viewsAjaxSettings.page =
            drupalSettings.viewsAjaxHistory.onloadPageItem;
        } else {
          // An entry from before a reload: its filters are in its own URL.
          const urlQuery = withoutViewKeys(
            parseQueryString(window.location.href, true),
          );
          viewsAjaxSettings = $.extend({}, viewsAjaxSettings, urlQuery);
          viewsAjaxSettings.page = urlQuery.page || 0;
        }
        options = {
          data: viewsAjaxSettings,
          url: drupalSettings.views.ajax_path,
        };
      }
    } else {
      options = $.extend(true, {}, window.history.state);
      options.data.view_dom_id = currentViewDomId(options.data);
    }

    // Drupal's AJAX options.
    const settings = $.extend(
      {
        submit: options.data,
        setClick: true,
        event: 'click',
        selector: `.view-dom-id-${options.data.view_dom_id}`,
        progress: { type: 'throbber' },
        httpMethod: 'GET',
      },
      options,
    );

    const viewsAjaxSubmit = Drupal.ajax(settings);
    // Trigger ajax call.
    viewsAjaxSubmit.execute();
  };

  /**
   * Unbind 'popstate' when adding a new state to avoid an infinite loop.
   *
   * We only use the 'popstate' event to trigger refresh on back of forward click.
   *
   * @param {object} options
   *   Object containing the values from views' AJAX call.
   * @param {string} url
   *   String with the current URL to be cleaned up.
   */
  const addState = (options, url) => {
    // The data in the history state must be serializable.
    const historyOptions = $.extend({}, options);

    // With several views per page, each pager has its own entry in the
    // comma-separated page parameter. Other views' pager links still hold the
    // entries from page load, so only take the changed pager's entry from them.
    const currentPage = parseQueryString(window.location.href).page;
    if (currentPage !== undefined && historyOptions.data.page !== undefined) {
      const pages = String(currentPage).split(',');
      const pagerElement = historyOptions.data.pager_element || 0;
      pages[pagerElement] = String(historyOptions.data.page).split(',')[
        pagerElement
      ];
      historyOptions.data.page = pages.join(',');
    }

    // Store the actual view's dom id.
    drupalSettings.viewsAjaxHistory.lastViewDomID = options.data.view_dom_id;
    $(window).off('popstate', loadView);
    window.history.pushState(
      cleanStateForHistory(historyOptions),
      document.title,
      cleanURL(url, options.data),
    );
    $(window).on('popstate', loadView);
    [current.url] = window.location.href.split('#');
    current.state = window.history.state;
  };

  // Listen from page load, so entries from before a reload still work.
  $(window).on('popstate', loadView);

  /**
   * Check to see if facets are enabled for the view.
   *
   * @param {string} viewName
   *   The view's machine name.
   *
   * @return {boolean}
   *   Whether the view has facets.
   */
  const hasFacets = (viewName) => {
    let facetsEnabled = false;
    if (drupalSettings.facets_views_ajax) {
      // Loop through the facets.
      $.each(drupalSettings.facets_views_ajax, (facetId, facetSettings) => {
        if (facetSettings.view_id === viewName) {
          // Yes, facets are enabled for this view.
          facetsEnabled = true;
        }
      });
    }

    return facetsEnabled;
  };

  /**
   * Override beforeSerialize to handle click on pager links.
   *
   * @param {HTMLElement} element
   *   The element the AJAX behavior is attached to.
   * @param {object} options
   *   Object containing AJAX options.
   */
  Drupal.Ajax.prototype.beforeSerialize = function beforeSerialize(
    element,
    options,
  ) {
    const domElement = element && $(element).get(0);
    // Check that we handle a click on a link, not a form submission.
    if (options.data.view_name && domElement && domElement.matches('a')) {
      const params = new URL($(element).attr('href'), window.location.href)
        .searchParams;

      // Core merges the pager link's query over the view's settings, so put
      // back the view's own value for any view key the link's query set.
      // @todo Remove this block when https://www.drupal.org/i/3636982 is
      //   fixed in all supported core versions.
      const viewElement = domElement.closest('[class*="js-view-dom-id-"]');
      const domIdClass =
        viewElement &&
        [...viewElement.classList].find((className) =>
          className.startsWith('js-view-dom-id-'),
        );
      const viewSettings =
        domIdClass &&
        drupalSettings.views.ajaxViews[
          `views_dom_id:${domIdClass.replace('js-view-dom-id-', '')}`
        ];
      if (viewSettings) {
        [...params.keys()].forEach((name) => {
          const key = viewKeyOf(name);
          if (key) {
            delete options.data[name];
            if (key in viewSettings) {
              options.data[key] = viewSettings[key];
            }
          }
        });
      }
      if (!$.isEmptyObject(drupalSettings.viewsAjaxHistory.excludeArgs)) {
        const keysToRemove = [];
        $.each(
          drupalSettings.viewsAjaxHistory.excludeArgs,
          (index, pathToExclude) => {
            params.forEach((value, key) => {
              if (key.startsWith(pathToExclude)) {
                keysToRemove.push(key);
              }
            });
          },
        );
        keysToRemove.forEach((key) => {
          params.delete(key);
        });
      }
      addState(options, `?${params.toString()}`);
    }

    // Call the original Drupal method with the right context.
    Drupal.ViewsAjaxHistory.beforeSerialize.call(this, element, options);
  };

  /**
   * Override beforeSubmit to handle exposed form submissions.
   *
   * @param {Array} formValues
   *   Object with all field values.
   * @param {jQuery} element
   *   jQuery DOM form element.
   * @param {object} options
   *   Object containing AJAX options.
   */
  Drupal.Ajax.prototype.beforeSubmit = function beforeSubmit(
    formValues,
    element,
    options,
  ) {
    if (options && options.data && options.data.view_name) {
      let url = `${original.path}?${new URLSearchParams(
        new FormData(element.get(0)),
      ).toString()}`;
      let currentQuery = parseQueryString(window.location.href);

      // Search API resets the selected facets when a filter changes, unless
      // the view preserves them (then they are hidden fields in the form).
      const { facets } = drupalSettings.viewsAjaxHistory;
      if (facets && !facets.preserve) {
        // With the default "f" key, matches "f", "f[]", "f[0]" and "f[12]",
        // but not "fo", "f[a]" or "field". The key is escaped in case it
        // contains regex characters.
        const facetKey = new RegExp(
          `^${facets.filterKey.replace(
            /[.*+?^${}()|[\]\\]/g,
            '\\$&',
          )}(\\[\\d*\\])?$`,
        );
        Object.keys(currentQuery).forEach((key) => {
          if (facetKey.test(key)) {
            delete currentQuery[key];
          }
        });
      }

      // Prepare ajax url
      const ajaxUrl = options.url.split('?')[0];
      let ajaxQuery = parseQueryString(options.url);

      // Remove the page number from the query string, as a new filter has been
      // applied and should return new results.
      if ($.inArray('page', Object.keys(currentQuery)) !== -1) {
        delete currentQuery.page;
        delete ajaxQuery.page;
      }

      // Copy selected values in history state.
      $.each(formValues, (index, field) => {
        // Field name ending with [] is a multi value field.
        if (/\[\]$/.test(field.name)) {
          if (!options.data[field.name]) {
            options.data[field.name] = [];
          }
          options.data[field.name].push(field.value);
        }
        // Regular field.
        else {
          options.data[field.name] = field.value;
        }
      });
      // Remove exposed data from the current query to leave behind any
      // non exposed form related query vars.
      $(element.get(0).elements)
        .filter('[name]')
        .each((index, formElement) => {
          const name = formElement.name ?? formElement.getAttribute('name');
          if (currentQuery[name]) {
            delete currentQuery[name];
            delete ajaxQuery[name];
          }
        });

      // If the exposed form has checkboxes, we need to check if these are
      // unchecked and if so, remove them from the url and history state.
      $(element.get(0).elements)
        .filter('input[type="checkbox"]')
        .each((index, checkbox) => {
          if (!checkbox.checked) {
            delete currentQuery[checkbox.name];
            delete options.data[checkbox.name];
            delete ajaxQuery[checkbox.name];
          }
        });

      // Helper function to remove multi-value query keys that match a given
      // name
      const removeMultiValueQueryKeys = (
        multiValueParamToRemove,
        queryParams,
      ) => {
        Object.getOwnPropertyNames(queryParams).forEach((queryKey) => {
          const queryKeyWithoutBracket = queryKey.replace(/\[\d+]$/, '');
          if (multiValueParamToRemove === queryKeyWithoutBracket) {
            delete queryParams[queryKey];
          }
        });
        return queryParams;
      };

      // If the exposed form has a multiple select.
      $(element.get(0).elements)
        .filter('select[multiple]')
        .each((index, select) => {
          if (select.selectedOptions.length === 0) {
            delete options.data[select.name];
            delete currentQuery[select.name];
            delete ajaxQuery[select.name];
          }
          // Pagers creates query params that are indexed like this:
          // ?someparam[0]=123,someparam[1]=456
          // instead of this:
          // ?someparam[]=123&someparam[]=456
          // We need to clear them out. The submitted form values will use the
          // non-indexed versions, and we can't have the indexed versions creating
          // a conflict.
          const nameWithoutBracket = select.name.replace(/\[]$/, '');
          currentQuery = removeMultiValueQueryKeys(
            nameWithoutBracket,
            currentQuery,
          );
          ajaxQuery = removeMultiValueQueryKeys(nameWithoutBracket, ajaxQuery);
        });

      url += (/\?/.test(url) ? '&' : '?') + buildQueryString(currentQuery);
      // Update options with updated ajax url.
      options.url = `${ajaxUrl}?${buildQueryString(ajaxQuery)}`;
      addState(options, url);
    }
    // Call the original Drupal method with the right context.
    Drupal.ViewsAjaxHistory.beforeSubmit.call(
      this,
      formValues,
      element,
      options,
    );
  };

  /**
   * Override beforeSend to clean up the Ajax submission URL.
   *
   * @param {XMLHttpRequest} xmlhttprequest
   *   Native Ajax object.
   * @param {object} options
   *   jQuery.ajax options.
   */
  Drupal.Ajax.prototype.beforeSend = function beforeSend(
    xmlhttprequest,
    options,
  ) {
    const data =
      typeof options.data === 'string' ? parseQuery(options.data) : {};

    if (data.view_name && options.type !== 'GET') {
      if (hasFacets(data.view_name) === true) {
        const currentQuery = parseQueryString(window.location.href);
        options.url = `${drupalSettings.views.ajax_path}?${buildQueryString(
          currentQuery,
        )}&${Drupal.ajax.WRAPPER_FORMAT}=drupal_ajax`;
      } else {
        // Override the URL to not contain any fields that were submitted.
        const delimiter =
          drupalSettings.views.ajax_path.indexOf('?') === -1 ? '?' : '&';
        options.url = `${drupalSettings.views.ajax_path}${delimiter}${Drupal.ajax.WRAPPER_FORMAT}=drupal_ajax`;
      }
    }
    // Call the original Drupal method with the right context.
    Drupal.ViewsAjaxHistory.beforeSend.call(this, xmlhttprequest, options);
  };
})(jQuery, Drupal, drupalSettings);

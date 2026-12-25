import $ from 'jquery';
import AjaxRequest from "@typo3/core/ajax/ajax-request.js";
import Icons from '@typo3/backend/icons.js';
import Notification from "@typo3/backend/notification.js";
import Modal from "@typo3/backend/modal.js";
import Severity from "@typo3/backend/severity.js";

const getIcon = (identifier, size = Icons.sizes.small) => {
  return Icons.getIcon(identifier, size);
};

/**
 * Saves the expanded state of the nodes. Changes are grouped and sent one request at a time: the server stores
 * them all in one list, so parallel requests would overwrite each other.
 */
const expandedStates = {
  pending: {},
  timer: null,
  isSending: false,

  save(uid, isExpanded) {
    this.pending[uid] = isExpanded ? 1 : 0;
    clearTimeout(this.timer);
    this.timer = setTimeout(() => this.send(), 200);
  },

  async send() {
    if (this.isSending || !Object.keys(this.pending).length) return;

    this.isSending = true;
    const states = this.pending;
    this.pending = {};
    try {
      const response = await new AjaxRequest(TYPO3.settings.ajaxUrls['w3c_categorymanager_toggle_expand']).post({ states: states });
      const result = await response.resolve();
      if (!result.success) throw new Error(result.message);
    } catch (error) {
      Notification.error('Error', 'Expand state not saved', 0.8);
    }
    this.isSending = false;
    this.send();
  },

  // Wait until everything is stored
  async flush() {
    clearTimeout(this.timer);
    while (this.isSending || Object.keys(this.pending).length) {
      this.send();
      await new Promise(resolve => setTimeout(resolve, 50));
    }
  },

  // The page is left before the last changes were sent
  sendOnLeave() {
    if (!Object.keys(this.pending).length) return;

    const data = new FormData();
    Object.entries(this.pending).forEach(([uid, state]) => data.append(`states[${uid}]`, state));
    this.pending = {};
    navigator.sendBeacon(TYPO3.settings.ajaxUrls['w3c_categorymanager_toggle_expand'], data);
  },
};

/**
 * Ignore case, accents, ligatures and the kind of apostrophe
 */
function normalize(text) {
  return text.toLowerCase()
    .normalize('NFD').replace(/\p{M}/gu, '')
    .replace(/œ/g, 'oe').replace(/æ/g, 'ae').replace(/ß/g, 'ss').replace(/’/g, "'")
    .replace(/\s+/g, ' ').trim();
}

$(function () {
  const $wrapper = $('.w3c_categorymanager');
  const $buttons = $('.toggle-category');
  const $filter = $('#w3c_categorymanager_filter');
  const $untranslated = $('#w3c_categorymanager_untranslated');
  const $details = $wrapper.find('details');
  // State chosen by the user. Filtering opens and closes nodes only temporarily.
  const expandedNodes = new Set($details.filter('[open]').get());

  if (!$wrapper.length || !$buttons.length) return;

  /**
   * Ask what to do when translating a category whose parents are not translated
   */
  $wrapper.on('click', '.translate-category', function (event) {
    const { uid, language, languageTitle, missingParents } = this.dataset;
    if (!missingParents) return;

    event.preventDefault();
    const formUrl = this.href;
    const labels = $wrapper.find('.category-tree').get(0).dataset;
    const values = { '%1$s': languageTitle, '%2$s': missingParents };

    Modal.advanced({
      title: labels.labelTitle,
      content: labels.labelMessage.replace(/%[12]\$s/g, placeholder => values[placeholder]),
      severity: Severity.warning,
      buttons: [
        {
          text: labels.labelCancel,
          btnClass: 'btn-default',
          name: 'cancel',
          trigger: (e, modal) => modal.hideModal(),
        },
        {
          text: labels.labelSingle,
          btnClass: 'btn-default',
          name: 'single',
          trigger: (e, modal) => {
            modal.hideModal();
            window.location.href = formUrl;
          },
        },
        {
          text: labels.labelAll,
          btnClass: 'btn-warning',
          name: 'all',
          active: true,
          trigger: async (e, modal) => {
            modal.hideModal();
            try {
              const response = await new AjaxRequest(TYPO3.settings.ajaxUrls['w3c_categorymanager_translate_parents'])
                .post({ uid: uid, language: language });
              const result = await response.resolve();
              if (result.success) {
                window.location.href = formUrl;
              } else {
                Notification.error(labels.labelError, result.message);
              }
            } catch (error) {
              Notification.error(labels.labelError);
            }
          },
        },
      ],
    });
  });

  $buttons.each(function () {
    const $button = $(this);
    const uid = $button.data('uid');
    let hidden = $button.data('state');
    const iconIdentifier = hidden ? 'actions-toggle-off' : 'actions-toggle-on';

    getIcon(iconIdentifier).then(iconMarkup => {
      $button.empty().append(iconMarkup);
    });

    /**
     * Toggle category visibility
     */
    $button.on('click', function () {
      hidden = $button.data('state');
      const data = { uid: uid, hidden: hidden ^ 1 };
      const request = new AjaxRequest(TYPO3.settings.ajaxUrls['w3c_categorymanager_toggle_hide']);

      let promise = request.post(data);

      promise.then(async function (response) {
        const resolved = await response.resolve();

        if (resolved.success) {
          const newIconIdentifier = resolved.hidden ? 'actions-toggle-off' : 'actions-toggle-on';
          const newIconMarkup = await getIcon(newIconIdentifier);

          $button.data('state', resolved.hidden).empty().append(newIconMarkup);
          Notification.success('Success', resolved.message, 1);
        } else {
          Notification.error('Error', resolved.message);
        }
      }, function (error) {
        Notification.error('Error', error.message, 1);
      });
    });
  });

  const restoreExpanded = () => $details.each(function () {
    this.open = expandedNodes.has(this);
  });

  const setExpanded = (details, isExpanded) => {
    if (expandedNodes.has(details) === isExpanded) return;
    isExpanded ? expandedNodes.add(details) : expandedNodes.delete(details);
    expandedStates.save(details.dataset.uid, isExpanded);
  };

  const isFiltered = () => normalize($filter.val()) !== '' || !!$untranslated.val();
  /**
   * Toggle category expands/collapses. The click is also triggered by the keyboard, but not by scripts opening nodes.
   */
  $wrapper.on('click', 'summary', function () {
    const details = this.parentElement;
    const wasOpen = details.open;
    // The browser toggles the node after the event, unless a button of the line was clicked
    setTimeout(() => {
      if (details.open !== wasOpen && !isFiltered()) setExpanded(details, details.open);
    });
  });
  $(window).on('pagehide', () => expandedStates.sendOnLeave());

  $wrapper.on('click', '[data-expand-all]', function () {
    const isExpanded = this.dataset.expandAll === '1';
    const isTemporary = isFiltered();
    $details.each(function () {
      this.open = isExpanded;
      if (!isTemporary) setExpanded(this, isExpanded);
    });
  });

  /**
   * Filter categories: shows the matching ones with their parents. Subcategories are shown too, except when
   * looking for untranslated categories.
   */
  const nodes = $wrapper.find('.category-tree li').get().map(li => ({
    li: li,
    title: normalize($(li).find('.category-title').first().text()),
    untranslated: (li.dataset.untranslated || '').split(' '),
  }));

  const applyFilter = () => {
    const filter = normalize($filter.val());
    const language = $untranslated.val();

    if (!isFiltered()) {
      nodes.forEach(({ li }) => $(li).show());
      $('#w3c_categorymanager_no_match').prop('hidden', true);
      restoreExpanded();
      return;
    }

    const visible = new Set();
    const opened = new Set();
    const matches = nodes.filter(({ title, untranslated }) => title.includes(filter) && (!language || untranslated.includes(language)));
    matches.forEach(({ li }) => {
      visible.add(li);
      if (!language) $(li).find('li').each((index, child) => visible.add(child));
      $(li).parents('li').each((index, parent) => {
        visible.add(parent);
        opened.add(parent);
      });
    });
    nodes.forEach(({ li }) => $(li).toggle(visible.has(li)));
    $details.each(function () {
      this.open = opened.has(this.parentElement);
    });
    $('#w3c_categorymanager_no_match').prop('hidden', visible.size > 0);
  };
  $filter.on('input', applyFilter);

  // Number of categories left to translate. The choice is kept, to go on after having translated one of them.
  $untranslated.find('option').each(function () {
    if (this.value) this.textContent += ` (${nodes.filter(({ untranslated }) => untranslated.includes(this.value)).length})`;
  });
  $untranslated.on('change', function () {
    sessionStorage.setItem('w3c_categorymanager_untranslated', this.value);
    applyFilter();
  });
  const storedLanguage = sessionStorage.getItem('w3c_categorymanager_untranslated');
  $untranslated.val($untranslated.find(`option[value="${storedLanguage || ''}"]`).length ? storedLanguage || '' : '');

  // The browser may restore the text when coming back to the page
  if (isFiltered()) applyFilter();

  /**
   * Store the new position, then display the tree again at the same scroll position
   */
  const getScrollParent = () => {
    let element = $wrapper.get(0);
    while (element && element.scrollTop === 0) element = element.parentElement;
    return element;
  };
  const scrollKey = 'w3c_categorymanager_scroll';
  const moveCategory = async data => {
    const errorLabel = $wrapper.find('.category-tree').data('label-move-error');
    try {
      await expandedStates.flush();
      const response = await new AjaxRequest(TYPO3.settings.ajaxUrls['w3c_categorymanager_move']).post(data);
      const result = await response.resolve();
      if (!result.success) {
        Notification.error(errorLabel, result.message);
        return;
      }
      sessionStorage.setItem(scrollKey, getScrollParent()?.scrollTop ?? 0);
      window.location.reload();
    } catch (error) {
      Notification.error(errorLabel);
    }
  };

  const storedScroll = Number(sessionStorage.getItem(scrollKey));
  sessionStorage.removeItem(scrollKey);
  if (storedScroll > 0) {
    // Only the element that scrolls accepts the value
    for (let element = $wrapper.get(0); element && element.scrollTop === 0; element = element.parentElement) {
      element.scrollTop = storedScroll;
    }
  }

  /**
   * Drag and drop. In the default language a category can be dropped before, after or into another one.
   * Translations follow the hierarchy of the default language, so they can only be sorted among their siblings.
   */
  const tree = $wrapper.find('.category-tree').get(0);
  const isDefaultLanguage = tree?.dataset.language === '0';
  let dragged = null;
  let drop = null;
  let openTimer = null;

  const isUntranslated = li => li.classList.contains('untranslated');
  const childrenOf = li => $(li).find('> details > ul > li').get();

  // Uid of the category to be placed after: the closest one before the position having a sorting in this language
  const getTargetUid = (siblings, index) => {
    const previous = siblings.slice(0, index).filter(li => li !== dragged && !isUntranslated(li)).pop();
    return previous ? Number(previous.dataset.uid) : 0;
  };

  const getDrop = (line, clientY) => {
    const li = line.closest('li');
    if (dragged.contains(li)) return null;

    const box = line.getBoundingClientRect();
    const ratio = (clientY - box.top) / box.height;
    const siblings = $(li.parentElement).children('li').get();

    if (!isDefaultLanguage) {
      if (li.parentElement !== dragged.parentElement) return null;
      const index = siblings.indexOf(li) + (ratio < 0.5 ? 0 : 1);
      // An untranslated category follows its preceding sibling, so nothing can be placed in between
      const next = siblings.slice(index).find(sibling => sibling !== dragged);
      if (next && isUntranslated(next)) return null;
      return { line, position: ratio < 0.5 ? 'before' : 'after', targetUid: getTargetUid(siblings, index) };
    }

    const parent = Number(li.parentElement.closest('li')?.dataset.uid ?? 0);
    const children = childrenOf(li);
    const isOpen = children.length > 0 && li.querySelector('details').open;
    if (ratio < 0.25) {
      return { line, position: 'before', parent, targetUid: getTargetUid(siblings, siblings.indexOf(li)) };
    }
    if (ratio > 0.75 && isOpen) {
      // The line below is the first child
      return { line, position: 'after', parent: Number(li.dataset.uid), targetUid: Number(li.dataset.uid) };
    }
    if (ratio > 0.75) {
      return { line, position: 'after', parent, targetUid: Number(li.dataset.uid) };
    }
    return {
      line,
      position: 'inside',
      parent: Number(li.dataset.uid),
      targetUid: getTargetUid(children, children.length) || Number(li.dataset.uid),
    };
  };

  const clearDrop = () => {
    drop?.line.classList.remove('drop-before', 'drop-after', 'drop-inside');
    drop = null;
  };

  const closeOpenTimer = () => {
    clearTimeout(openTimer?.id);
    openTimer = null;
  };

  tree?.addEventListener('dragstart', event => {
    // Positions are only meaningful when all siblings are visible
    if (!event.target.matches?.('.line[draggable="true"]') || isFiltered()) {
      event.preventDefault();
      return;
    }
    dragged = event.target.closest('li');
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', $(dragged).find('.category-title').first().text());
    event.target.classList.add('is-dragged');
  });

  tree?.addEventListener('dragover', event => {
    const line = event.target.closest?.('.line');
    if (!dragged || !line) return;

    clearDrop();
    drop = getDrop(line, event.clientY);
    if (drop) {
      event.preventDefault();
      line.classList.add('drop-' + drop.position);
    }

    // Open the node when staying on it
    const details = line.closest('details');
    const isClosedNode = details && !details.open && line.parentElement.parentElement === details && !dragged.contains(details);
    if (!isClosedNode) {
      closeOpenTimer();
    } else if (openTimer?.details !== details) {
      closeOpenTimer();
      openTimer = { details, id: setTimeout(() => { details.open = true; }, 700) };
    }
  });

  tree?.addEventListener('drop', event => {
    if (!dragged || !drop) return;
    event.preventDefault();

    const { parent, targetUid, position, line } = drop;
    const data = { cutUid: Number(dragged.dataset.uid), targetUid, pid: new URLSearchParams(window.location.search).get('id') };
    if (parent !== undefined) data.parent = parent;
    // Show the category at its new place
    const details = line.closest('li').querySelector(':scope > details');
    if (position === 'inside' && details) {
      setExpanded(details, true);
    } else if (position === 'inside') {
      expandedStates.save(parent, true);
    }
    $(line).parents('details').each(function () {
      if (this.open) setExpanded(this, true);
    });
    moveCategory(data);
  });

  tree?.addEventListener('dragend', () => {
    clearDrop();
    closeOpenTimer();
    $(tree).find('.is-dragged').removeClass('is-dragged');
    dragged = null;
  });
});

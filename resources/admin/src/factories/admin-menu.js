export default function (module, exports, requireModule) {
  const read = (key, fallback = []) => {
    const value = localStorage.getItem(key);
    if (value === null || value === 'undefined') return fallback;
    try { return JSON.parse(value); } catch { return fallback; }
  };
  function validMenus(items) {
    return Array.isArray(items) && items.every(item => item && typeof item === 'object' &&
      ['sidebar', 'dropdown'].includes(item.navigation?.presentation) &&
      ['internal', 'external'].includes(item.navigation?.target) &&
      (item.list === undefined || validMenus(item.list)));
  }
  function activeMenus(items) {
    if (!validMenus(items)) return [];
    return items.map(item => ({...item, navigation: {...item.navigation},
      ...(item.list === undefined ? {} : {list: activeMenus(item.list)})}));
  }
  function findTrail(items, matches) {
    for (const item of items || []) {
      const children = findTrail(item.list, matches);
      if (children) return [item, ...children];
      if (matches(item)) return [item];
    }
    return null;
  }
  function trail(items, path) {
    return findTrail(items, item => item.navigation.target === 'internal' && item.url === path);
  }
  function currentTrail(items, path, topId, sectionId) {
    const selected = (nodes, id) => nodes?.find(item => id !== undefined && id !== '' && item.id === id) || nodes?.find(item => item.active);
    const top = selected(items, topId);
    if (!top) return null;
    const section = selected(top.list, sectionId);
    const scope = section ? [top, section] : [top];
    const found = trail([scope[scope.length - 1]], path);
    return found ? [...scope.slice(0, -1), ...found] : null;
  }
  function sidebar(store, items, visible) {
    localStorage.setItem('activeNav', JSON.stringify(items));
    localStorage.setItem('showAside', String(visible));
    store?.dispatch('addsubMenu', items);
    store?.dispatch('addshowAside', visible);
  }
  function clearSidebar(store) {
    localStorage.removeItem('navIndex');
    sidebar(store, [], false);
  }
  function cacheMenus(items, store) {
    const menu = activeMenus(items);
    localStorage.setItem('menuList', JSON.stringify(menu));
    if (!menu.length) clearSidebar(store);
    return menu;
  }
  exports.activeMenus = activeMenus;
  exports.cacheMenus = cacheMenus;
  exports.read = read;
  exports.trail = trail;
  exports.methods = {
    activeMenus,
    cacheMenus(items) { return cacheMenus(items, this.$store); },
    clearMenuSelection() {
      this.createdActive = ''; this.subActiveId = '';
      this.menuList.forEach(item => this.$set(item, 'active', false));
      clearSidebar(this.$store);
    },
    activateMenu(menu, path = this.$route.path, clicked) {
      const found = (clicked && findTrail(menu, item => item === clicked || (clicked.id !== undefined && item.id === clicked.id))) ||
        currentTrail(menu, path, this.createdActive, this.subActiveId) || trail(menu, path);
      if (!found) return false;
      const [top, section] = found;
      for (const item of menu) {
        this.$set(item, 'active', item === top);
        for (const child of item.list || []) this.$set(child, 'active', item === top && child === section);
      }
      this.createdActive = top.id; this.subActiveId = section?.id || '';
      const items = top.navigation.presentation === 'dropdown' && section ? section.list || top.list || [] : top.list || [];
      sidebar(this.$store, items, items.length > 0);
      localStorage.setItem('menuList', JSON.stringify(menu));
      localStorage.setItem('navIndex', path);
      return true;
    },
    replaceMenus(items) {
      this.menuList = this.cacheMenus(items);
      if (!this.menuList.length) { this.createdActive = ''; this.subActiveId = ''; return; }
      this.setActiveNav();
    },
    async refreshResourcesMenu() {
      try {
        const {data: payload} = await requireModule('7ded').d({languagesys: this.zjmf_lang_type});
        if (this._isDestroyed || this._isBeingDestroyed || !payload || Number(payload.status) !== 200 || !Array.isArray(payload.data)) return;
        this.replaceMenus(payload.data);
      } catch {
        // Keep the current validated tree; the next layout creation retries.
      }
    }
  };
}

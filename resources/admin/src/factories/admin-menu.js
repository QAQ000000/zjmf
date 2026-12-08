export default function (module, exports, requireModule) {
  const language = requireModule('7ded');
  const read = (key, fallback = []) => {
    const value = localStorage.getItem(key);
    if (value === null || value === 'undefined') return fallback;
    try { return JSON.parse(value); } catch { return fallback; }
  };
  function activeMenus(items) {
    return (items || []).map(item => Number(item.id) === 1895 ? {...item, name: 'resources', url: '/zjmf-api'} : item)
      .filter(item => Number(item.id) !== 1903 && item.name !== 'plugins' && item.name !== 'modulePlugin' &&
        !['appStore', 'appDetail', 'appStoreNew', 'appInner', 'appLeaderboard', 'appList', 'myApp', 'installProgress',
          'developer', 'customerDeveloperList', 'applicationList', 'applicationDetail', 'appCheckList', 'commentList', 'hotApp', 'highlyRecommended'].includes(item.name) &&
        !/(?:^|[\/#])(?:app_store|app-store|app-detail|app-inner|app-list|app-leaderboard|my-app|install-progress|customer-developer|application-list|application-detail|appcheck-list|comment-list|hot-app|highly-recommended)(?:[/?#]|$)|(?:^|[\/#])customer-view\/developer(?:[/?#]|$)|^https?:\/\/market\.idcsmart\.com(?:[/?#]|$)/.test(item.url || '') &&
        !/(?:^|[\/#])(?:plugins|addons|module-plugin)(?:[/?#]|$)/.test(item.url || ''))
      .map(item => item.list ? {...item, list: activeMenus(item.list)} : {...item});
  }
  function trail(items, path) {
    for (const item of items || []) {
      const children = trail(item.list, path);
      if (children) return [item, ...children];
      if ((item.url || '').split(',').includes(path)) return [item];
    }
    return null;
  }
  function sidebar(page, items, visible) {
    localStorage.setItem('activeNav', JSON.stringify(items));
    localStorage.setItem('showAside', String(visible));
    page.$store.dispatch('addsubMenu', items);
    page.$store.dispatch('addshowAside', visible);
  }
  exports.activeMenus = activeMenus;
  exports.read = read;
  exports.methods = {
    activeMenus,
    activateMenu(menu, path = this.$route.path) {
      const found = trail(menu, path);
      if (!found || found.length < 2) return false;
      const [top, section] = found;
      for (const item of menu) {
        this.$set(item, 'active', item === top);
        for (const child of item.list || []) this.$set(child, 'active', item === top && child === section);
      }
      this.createdActive = top.id; this.subActiveId = section.id;
      const dropdown = [6, 1897, 1895, 1904].includes(Number(top.id));
      sidebar(this, dropdown ? section.list || top.list || [] : top.list || [], true);
      localStorage.setItem('menuList', JSON.stringify(menu));
      localStorage.setItem('navIndex', path);
      return true;
    },
    async refreshResourcesMenu() {
      try {
        const {data: payload} = await language.d({languagesys: this.zjmf_lang_type});
        if (this._isDestroyed || this._isBeingDestroyed || !payload || Number(payload.status) !== 200 || !Array.isArray(payload.data)) return;
        this.menuList = activeMenus(payload.data);
        localStorage.setItem('menuList', JSON.stringify(this.menuList));
        if (!this.activateMenu(this.menuList)) {
          this.menuList.forEach(item => this.$set(item, 'active', false));
          this.createdActive = ''; this.subActiveId = '';
          localStorage.removeItem('navIndex');
          sidebar(this, [], false);
          for (const item of this.menuList) this.setAsideMenu(item, this.$route);
        }
      } catch {
        // The saved menu remains usable; the next layout creation retries.
      }
    }
  };
}

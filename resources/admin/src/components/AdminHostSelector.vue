<template>
  <el-select ref="select" class="ml-10 admin-host-selector" :class="statusClass" style="width:200px"
    size="small" :value="value" filterable remote :remote-method="search" :loading="loading"
    placeholder="输入 #ID、IP 或商品名" @change="choose" @visible-change="visibleChanged">
    <el-option v-for="host in options" :key="host.id" :value="host.id" :label="'#' + host.id + '-' + host.name">
      <span :style="{color: host.domainstatus.color || ''}">#{{ host.id }}-{{ host.name }}</span>
      <span style="float:right;margin-left:12px">{{ host.type }}</span>
    </el-option>
    <li v-if="!loading && rows.length === 0" style="list-style:none;padding:6px 20px" role="presentation">无匹配主机</li>
    <li v-if="hasMore || cursors.length > 1" class="admin-host-selector-pages" role="presentation"
      style="list-style:none;padding:6px 20px" @mousedown.prevent @click.stop>
      <el-button v-if="cursors.length > 1" size="mini" :disabled="loading" @click.stop="previous">上一批</el-button>
      <el-button v-if="hasMore" size="mini" :disabled="loading" @click.stop="more">加载更多</el-button>
    </li>
  </el-select>
</template>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  const request = requireModule('a27e').a;

  exports.pageLifecycle = {
    created() { this._hostTasks = {alive: true, timeouts: new Set()}; },
    beforeDestroy() {
      this._hostTasks.alive = false;
      this.stopHostTimers();
      this._hostTasks.timeouts.forEach(clearTimeout);
      this._hostTasks.timeouts.clear();
    },
    methods: {
      hostTaskActive(hid = this.hid) {
        return !this._isDestroyed && !this._isBeingDestroyed && this._hostTasks?.alive !== false && String(hid) === String(this.hid);
      },
      stopHostTimers() {
        this._powerStatusGeneration = (this._powerStatusGeneration || 0) + 1;
        for (const name of ['timer', 'reinstallTimer', 'PowerStatusTimer']) {
          clearInterval(this[name]);
          this[name] = null;
        }
      },
      scheduleHostAction(action, delay) {
        if (!this.hostTaskActive()) return;
        const hid = this.hid;
        const timer = setTimeout(() => {
          this._hostTasks.timeouts.delete(timer);
          if (this.hostTaskActive(hid)) action();
        }, delay);
        this._hostTasks.timeouts.add(timer);
      }
    }
  };

  exports.default = {
    name: 'AdminHostSelector',
    props: {uid: {type: [Number, String], required: true}, value: {type: [Number, String], required: true}, statusClass: String},
    data() {
      return {rows: [], selected: null, keyword: '', loading: false, hasMore: false, nextBefore: null, cursors: [null], requestId: 0};
    },
    computed: {
      options() {
        const rows = this.rows.slice(0, 50);
        return this.selected && !rows.some(row => String(row.id) === String(this.selected.id)) ? [this.selected, ...rows] : rows;
      }
    },
    created() { return this.load(null, [null]); },
    beforeDestroy() { this.requestId++; },
    methods: {
      search(keyword) {
        this.keyword = String(keyword || '').trim();
        this.rows = [];
        this.cursors = [null];
        this.hasMore = false;
        this.nextBefore = null;
        return this.load(null, [null]);
      },
      visibleChanged(open) {
        if (open && this.keyword) this.search('');
      },
      async load(before, cursors) {
        const requestId = ++this.requestId;
        this.loading = true;
        try {
          const {data} = await request({url: 'common/host_list', params: {
            selector: 1, uid: this.uid, hid: this.value, keywords: this.keyword,
            ...(before ? {before_id: before} : {})
          }});
          if (requestId !== this.requestId || this._isDestroyed || this._isBeingDestroyed) return;
          if (data.status !== 200) {
            this.$message.error(data.msg || this.$lang.request_failed);
            return;
          }
          this.rows = (data.host_list || []).slice(0, 50);
          this.selected = data.selected_host || null;
          this.hasMore = Boolean(data.has_more);
          this.nextBefore = data.next_before_id;
          this.cursors = cursors;
        } catch (error) {
          if (requestId === this.requestId && !error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
        } finally {
          if (requestId === this.requestId) this.loading = false;
        }
      },
      more() {
        if (!this.loading && this.hasMore) return this.load(this.nextBefore, [...this.cursors, this.nextBefore]);
      },
      previous() {
        if (!this.loading && this.cursors.length > 1) {
          const cursors = this.cursors.slice(0, -1);
          return this.load(cursors[cursors.length - 1], cursors);
        }
      },
      choose(hid) {
        if (String(hid) === String(this.value)) return;
        this.$emit('input', hid);
        this.$emit('change', hid);
      }
    },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>

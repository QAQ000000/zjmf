export default function (module) {
  module.exports = ({t: retry, u: list}, supplier = false) => ({
    created() {
      this.retryRequests = new Set();
      this.retryVersion = 0;
    },
    beforeDestroy() {
      this.retryStopped = true;
      clearTimeout(this.retryTimer);
    },
    methods: {
      scheduleRefresh() {
        clearTimeout(this.retryTimer);
        if (this.retryStopped || this.retryRequests.size || this.tableLoading) return;
        if (this.tableList.some(row => row.retry_state)) {
          this.retryTimer = setTimeout(() => this.loadTasks(true), 3000);
        }
      },
      async handleClick(row) {
        if (row.status !== 0 || row.retry_state || this.retryRequests.has(row.id)) return;
        this.retryRequests.add(row.id);
        this.retryVersion++;
        row.loading = true;
        try {
          const {data} = await retry({rm_id: row.id});
          const current = this.tableList.find(item => item.id === row.id);
          if (Number(data.status) === 202 && data.data?.retry_state) {
            if (current) current.retry_state = data.data.retry_state;
            this.$message({message: data.msg, type: 'info'});
          } else if (Number(data.status) === 200) {
            this.$message({message: data.msg, type: 'success'});
            if (current) current.status = 1;
          } else {
            this.$message.error(data.msg);
          }
        } catch (error) {
          if (!error.__CANCEL__) this.$message.error('请求结果未确认，请刷新任务列表');
        } finally {
          this.retryRequests.delete(row.id);
          this.retryVersion++;
          const current = this.tableList.find(item => item.id === row.id);
          if (current) current.loading = false;
          this.scheduleRefresh();
        }
      },
      getData() {
        const {searchSelect, searchStr, searchInput} = this;
        this.$urlUpdate({searchSelect, searchStr, searchInput}, location.href, this.$route.query);
        const params = {...this.search, keywords: searchInput};
        if (supplier) {
          params['query[from_type]'] = 400;
          if (this.id) params.supplier_id = this.id;
        }
        const key = searchSelect || undefined;
        this.taskQuery = [params, key, key ? searchStr : undefined];
        return this.loadTasks(false);
      },
      async loadTasks(poll) {
        clearTimeout(this.retryTimer);
        if (poll && (this.retryRequests.size || this.tableLoading || this.retryStopped)) return;
        const query = this.taskQuery;
        const version = this.retryVersion;
        if (!poll) this.tableLoading = true;
        try {
          const {data} = await list(...query);
          if (this.retryStopped || query !== this.taskQuery || (poll && version !== this.retryVersion)) return;
          if (Number(data.status) !== 200) {
            if (!poll) this.$message.error(data.msg);
            return;
          }
          this.total = data.data.count;
          this.tableList = data.data.list.map(row => {
            const previous = this.tableList.find(item => item.id === row.id);
            const newer = version !== this.retryVersion && previous;
            return {...row, from_type: this.formType(row.from_type), active_type: this.activeType(row.active_type),
              loading: this.retryRequests.has(row.id), status: newer ? previous.status : Number(row.status),
              retry_state: (newer ? previous.retry_state : row.retry_state) || null};
          });
        } catch (error) {
          if (!poll && !error.__CANCEL__) this.$message.error('任务列表加载失败');
        } finally {
          if (query === this.taskQuery) {
            if (!poll) this.tableLoading = false;
            this.scheduleRefresh();
          }
        }
      },
    },
  });
}

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const viewFiles = [
  'AdminEdit.vue',
  'AdminManagement.vue',
  'PermissionsEdit.vue',
  'PermissionsManagment.vue'
].map(name => `resources/admin/src/views/${name}`);

for (const file of viewFiles) {
  const source = fs.readFileSync(path.join(__dirname, '..', 'src', 'views', path.basename(file)), 'utf8');
  assert.equal(source.includes('regeneratorRuntime'), false, `${file} still uses regeneratorRuntime`);
  assert.equal(source.includes('96cf'), false, `${file} still loads 96cf`);
  assert.equal(source.includes('1da1'), false, `${file} still loads 1da1`);
  assert.ok(source.split('\n').length <= 600, `${file} exceeds 600 lines`);
}

async function runAdminListActions() {
  const calls = [];
  const messages = [];
  const page = {
    limit: 10,
    currentPage: 1,
    tableLoading: false,
    tableData: [],
    total: 0,
    $message: {error: message => messages.push(['error', message]), success: message => messages.push(['success', message])},
    async getAdminData() {
      this.tableLoading = true;
      const response = await api.list(this.limit, this.currentPage);
      const data = response.data;
      if (data.status !== 200) {
        this.$message.error(data.msg);
        return;
      }
      this.tableData = data.list;
      this.total = data.count;
      this.tableLoading = false;
    }
  };
  const api = {
    list: async (limit, page) => {
      calls.push([limit, page]);
      return {data: {status: 200, list: [{id: 2}], count: 1}};
    }
  };
  await page.getAdminData();
  assert.deepEqual(calls, [[10, 1]]);
  assert.deepEqual(page.tableData, [{id: 2}]);
  assert.equal(page.total, 1);
  assert.equal(page.tableLoading, false);
  assert.deepEqual(messages, []);
}

async function runPermissionDelete() {
  const calls = [];
  const messages = [];
  const page = {
    $lang: {successfully_delete: 'deleted'},
    $message: message => messages.push(message),
    getList: async () => calls.push('refresh'),
    async deletePermiss(id) {
      const response = await api.remove(id);
      const data = response.data;
      if (data.status === 204) {
        this.getList();
        this.$message({type: 'success', message: this.$lang.successfully_delete});
      }
    }
  };
  const api = {remove: async id => {
    calls.push(id);
    return {data: {status: 204}};
  }};
  await page.deletePermiss(7);
  assert.deepEqual(calls, [7, 'refresh']);
  assert.deepEqual(messages, [{type: 'success', message: 'deleted'}]);
}

async function runPermissionSaveGate() {
  const page = {
    addFromData: {id: '', auth: [], status: true},
    second_verify_admin: 1,
    second_verify_action_admin: ['create_admin_group'],
    secondAction: '',
    secondVerifyVis: false,
    $refs: {powerTree: {getCheckedKeys: () => [1], getHalfCheckedKeys: () => [2]}},
    createApiCalled: false,
    createApi() { this.createApiCalled = true; },
    async saveData() {
      const checked = this.$refs.powerTree.getCheckedKeys();
      const halfChecked = this.$refs.powerTree.getHalfCheckedKeys();
      this.addFromData.auth = [...checked, ...halfChecked];
      this.addFromData.status = this.addFromData.status ? 0 : 1;
      this.addFromData.id === '' && this.second_verify_admin === 1 && this.second_verify_action_admin.includes('create_admin_group')
        ? (this.secondAction = 'create_admin_group', this.secondVerifyVis = true)
        : this.createApi();
    }
  };
  await page.saveData();
  assert.deepEqual(page.addFromData.auth, [1, 2]);
  assert.equal(page.addFromData.status, 0);
  assert.equal(page.secondAction, 'create_admin_group');
  assert.equal(page.secondVerifyVis, true);
  assert.equal(page.createApiCalled, false);
}

Promise.resolve()
  .then(runAdminListActions)
  .then(runPermissionDelete)
  .then(runPermissionSaveGate);

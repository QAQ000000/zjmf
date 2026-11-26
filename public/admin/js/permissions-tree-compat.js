/* Readable compatibility module for the legacy PermissionsEdit webpack chunk. */
(window.webpackJsonp = window.webpackJsonp || []).push([[], {
  'zjmf-permissions-tree': function (module) {
    'use strict';
    var groupPrefix = 'zjmf-permission-group:';

    function isGroup(id) {
      return String(id).indexOf(groupPrefix) === 0;
    }

    function prepareTree(auths) {
      var roots = [], unnamed = [];
      function labelNode(node) {
        var copy = Object.assign({}, node);
        if (!String(copy.title || '').trim()) {
          copy.title = String(copy.name || '').replace(/^app\\admin\\controller\\/i, '') || ('权限 ' + copy.id);
        }
        if (copy.sublevel) copy.sublevel = copy.sublevel.map(labelNode);
        return copy;
      }
      (auths || []).forEach(function (node) {
        if (!String(node.title || '').trim() && !(node.sublevel || []).length) {
          unnamed.push(labelNode(node));
        } else {
          roots.push(labelNode(node));
        }
      });
      if (!unnamed.length) return roots;
      var batches = [];
      for (var i = 0; i < unnamed.length; i += 100) {
        batches.push({
          id: groupPrefix + i,
          title: '接口权限（' + (i + 1) + '–' + Math.min(i + 100, unnamed.length) + '）',
          sublevel: unnamed.slice(i, i + 100)
        });
      }
      roots.push({id: groupPrefix + 'root', title: '其他接口权限', sublevel: batches});
      return roots;
    }

    function filterTree(vm, value) {
      var tree = vm.$refs.powerTree;
      if (!tree) return;
      tree.filter(value);
      // ElementUI expands every matching branch. Keep batches folded so broad
      // searches cannot synchronously mount thousands of matching checkboxes.
      var group = tree.getNode(groupPrefix + 'root');
      if (group) group.childNodes.forEach(function (batch) { batch.expanded = false; });
    }

    function submit(vm, request) {
      var tree = vm.$refs.powerTree;
      var payload = Object.assign({}, vm.addFromData, {
        // Half-checked parents belong only in the request. Writing them back to
        // default-checked-keys would select all their children on a failed save.
        auth: tree.getCheckedKeys().concat(tree.getHalfCheckedKeys()).filter(function (id) {
          return !isGroup(id);
        }),
        // This switch represents "disabled". Convert only the outbound copy;
        // validation errors or cancelled verification must not flip the switch.
        status: vm.addFromData.status ? 0 : 1
      });
      vm.btnLoading = true;
      return request(payload).then(function (response) {
        if (response.data.status === 200) {
          vm.$message.success(response.data.msg);
          vm.empty();
          vm.goBack();
        } else {
          vm.$message.error(response.data.msg);
        }
      }).finally(function () { vm.btnLoading = false; });
    }

    function patch(options, api) {
      var methods = options.methods;
      var empty = methods.empty;
      methods.empty = function () {
        empty.call(this);
        this.addFromData.user = [];
      };
      methods.detailPermiss = function () {
        var vm = this, token = {};
        vm._permissionLoadToken = token;
        var editing = vm.addFromData.id !== '';
        return (editing ? api.d(vm.addFromData.id) : api.g()).then(function (response) {
          if (vm._permissionLoadToken !== token) return;
          var data = response.data;
          if (data.status !== 200) return vm.$message.error(data.msg);
          if (editing && !data.role) return;
          vm.addFromData.auth = [];
          vm.addFromData.user = [];
          if (editing) {
            vm.addFromData.name = data.role.name;
            vm.addFromData.remark = data.role.remark;
            vm.addFromData.status = Number(data.role.status) !== 1;
            vm.addFromData.user = (data.user || []).filter(function (user) {
              return user.user_login !== null;
            }).map(function (user) { return {id: user.id, user_login: user.user_login}; });
          }
          vm.seleceArray = prepareTree(data.auths);
          return vm.$nextTick(function () {
            if (vm._permissionLoadToken !== token || !vm.$refs.powerTree) return;
            vm.addFromData.auth = (data.auth_select || []).filter(function (id) {
              var node = vm.$refs.powerTree.getNode(id);
              return node && node.isLeaf && !isGroup(id);
            });
            if (vm.filterText) filterTree(vm, vm.filterText);
          });
        });
      };
      options.watch.filterText = function (value) {
        var vm = this;
        clearTimeout(vm._permissionFilterTimer);
        vm._permissionFilterTimer = setTimeout(function () { filterTree(vm, value); }, 200);
      };
      methods.filterNode = function (value, data) {
        return !value || (!isGroup(data.id) && String(data.title || '').indexOf(value) !== -1);
      };
      methods.checkAll = function () {
        var tree = this.$refs.powerTree;
        this.seleceArray.forEach(function (node) { tree.setChecked(node.id, true, true); });
      };
      methods.cancelAll = function () {
        var tree = this.$refs.powerTree;
        this.seleceArray.forEach(function (node) { tree.setChecked(node.id, false, true); });
        this.addFromData.auth = [];
      };
      methods.saveData = function () {
        var editing = this.addFromData.id !== '';
        var action = editing ? 'modify_admin_group' : 'create_admin_group';
        if (this.second_verify_admin === 1 && this.second_verify_action_admin.includes(action)) {
          this.secondAction = action;
          this.secondVerifyVis = true;
          return;
        }
        return editing ? this.editApi() : this.createApi();
      };
      methods.createApi = function () { return submit(this, api.a); };
      methods.editApi = function () { return submit(this, api.e); };
      var beforeDestroy = options.beforeDestroy;
      options.beforeDestroy = function () {
        this._permissionLoadToken = null;
        clearTimeout(this._permissionFilterTimer);
        if (beforeDestroy) beforeDestroy.call(this);
      };
      return options;
    }
    patch.prepareTree = prepareTree;
    module.exports = patch;
  }
}]);

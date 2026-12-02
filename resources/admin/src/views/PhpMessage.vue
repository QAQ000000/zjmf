<template>
<div v-if="phpSummary">
  <p>{{ $lang.php_version }} {{ phpSummary.php_version }}</p>
  <el-table :data="phpSummary.extensions" border="">
    <el-table-column prop="name" :label="$lang.name"></el-table-column>
    <el-table-column :label="$lang.state">
      <template slot-scope="scope">{{ scope.row.enabled ? $lang.yes : $lang.no }}</template>
    </el-table-column>
  </el-table>
</div>
</template>

<script>
// Baseline module 3b7d in js/PhpMessage~f71cff67.d97bbf54.js:1:91
export default function (t, n, e) {
  "use strict";

  e.r(n);
  var r = __adminRender0,
    u = __adminStaticRenderFns0,
    c = (e("96cf"), e("1da1")),
    o = e("51bf"),
    a = {
      metaInfo: {
        title: window.zjmf_cw_lang.php_info
      },
      data: function () {
        return {
          phpSummary: null
        };
      },
      methods: {
        getList: async function () {
          this.phpSummary = null;
          try {
            var response = await Object(o["j"])();
            var result = response.data;
            if (response.status !== 200 || result.status !== 200 || !result.data) return false;
            this.phpSummary = {
              php_version: result.data.php_version,
              extensions: Object.entries(result.data.extensions).map(function (entry) {
                return {name: entry[0], enabled: entry[1]};
              })
            };
          } catch (error) {
            return false;
          }
        }
      },
      mounted: function () {
        this.getList();
      }
    },
    i = a,
    s = (e("7153"), e("2877")),
    f = Object(s["a"])(i, r, u, !1, null, null, null);
  n["default"] = f.exports;
}
</script>

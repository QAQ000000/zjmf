<template>
<div>
  <h2>{{ $lang.task_queue }}</h2>
  <taskQueueList></taskQueueList>
</div>
</template>

<script>
// Baseline module 14b6 in js/taskQueue~31ecd969.cd10ea73.js:1:189
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = a("1789"),
    s = {
      components: {
        taskQueueList: o["a"]
      }
    },
    c = s,
    i = a("2877"),
    l = Object(i["a"])(c, r, n, !1, null, null, null);
  e["default"] = l.exports;
}
</script>

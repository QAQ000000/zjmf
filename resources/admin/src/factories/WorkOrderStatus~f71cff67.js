export default {
  // Baseline module 1d4a in js/WorkOrderStatus~f71cff67.3b03ebaa.js:1:96
  "0:1d4a": function (t, e, a) {},
  // Baseline module 5394 in js/WorkOrderStatus~f71cff67.3b03ebaa.js:1:119
  "0:5394": function (t, e, a) {
  "use strict";

  a.d(e, "e", function () {
    return s;
  }), a.d(e, "d", function () {
    return n;
  }), a.d(e, "a", function () {
    return o;
  }), a.d(e, "c", function () {
    return i;
  }), a.d(e, "b", function () {
    return l;
  });
  var r = a("a27e");
  function s() {
    return Object(r["a"])({
      url: "list_ticket_status"
    });
  }
  function n(t) {
    return Object(r["a"])({
      url: "list_ticket_status/" + t
    });
  }
  function o(t) {
    return Object(r["a"])({
      url: "add_ticket_status",
      method: "post",
      data: t
    });
  }
  function i(t) {
    return Object(r["a"])({
      url: "save_ticket_status",
      method: "post",
      data: t
    });
  }
  function l(t) {
    return Object(r["a"])({
      url: "delete_ticket_status",
      method: "post",
      data: t
    });
  }
},
  // Baseline module b12a in js/WorkOrderStatus~f71cff67.3b03ebaa.js:1:8110
  "0:b12a": function (t, e, a) {
  "use strict";

  var r = a("1d4a"),
    s = a.n(r);
  s.a;
},
}

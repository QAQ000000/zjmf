export default {
  // Baseline module 4662 in js/GroupList~f71cff67.2b4379ed.js:1:5774
  "0:4662": function (t, e, n) {
  "use strict";

  var a = n("5c09"),
    r = n.n(a);
  r.a;
},
  // Baseline module 5c09 in js/GroupList~f71cff67.2b4379ed.js:1:5840
  "0:5c09": function (t, e, n) {},
  // Baseline module bdf0 in js/GroupList~f71cff67.2b4379ed.js:1:5863
  "0:bdf0": function (t, e, n) {
  "use strict";

  n.d(e, "n", function () {
    return r;
  }), n.d(e, "g", function () {
    return s;
  }), n.d(e, "c", function () {
    return i;
  }), n.d(e, "d", function () {
    return c;
  }), n.d(e, "m", function () {
    return l;
  }), n.d(e, "f", function () {
    return u;
  }), n.d(e, "i", function () {
    return d;
  }), n.d(e, "b", function () {
    return g;
  }), n.d(e, "j", function () {
    return f;
  }), n.d(e, "h", function () {
    return p;
  }), n.d(e, "a", function () {
    return _;
  }), n.d(e, "k", function () {
    return m;
  }), n.d(e, "e", function () {
    return h;
  }), n.d(e, "l", function () {
    return b;
  });
  var a = n("a27e");
  function r(t, e, n, r) {
    return Object(a["a"])({
      url: "servers_list",
      params: {
        limit: t,
        page: e,
        search: n,
        gid: r
      }
    });
  }
  function s(t) {
    return Object(a["a"])({
      url: "delete_servers/".concat(t),
      method: "delete"
    });
  }
  function i() {
    return Object(a["a"])({
      url: "servers_add"
    });
  }
  var o = {
    headers: {
      "Content-Type": "multipart/form-data"
    }
  };
  function c(t) {
    return Object(a["a"])({
      url: "servers_add_post",
      method: "post",
      data: t,
      config: o
    });
  }
  function l(t) {
    return Object(a["a"])({
      url: "edit_servers/".concat(t),
      method: "get"
    });
  }
  function u(t) {
    return Object(a["a"])({
      url: "delete_server_groups/".concat(t),
      method: "delete"
    });
  }
  function d(t) {
    return Object(a["a"])({
      url: "edit_server_groups/".concat(t)
    });
  }
  function g(t) {
    return Object(a["a"])({
      url: "create_groups_post",
      method: "post",
      data: t
    });
  }
  function f(t) {
    return Object(a["a"])({
      url: "edit_server_groups_post",
      method: "post",
      data: t
    });
  }
  function p(t) {
    return Object(a["a"])({
      url: "edit_servers_post",
      method: "post",
      data: t
    });
  }
  function _(t) {
    return Object(a["a"])({
      url: "server_test_link/".concat(t),
      method: "post"
    });
  }
  function m(t, e) {
    return Object(a["a"])({
      url: "groups_list",
      params: {
        limit: t,
        page: e
      }
    });
  }
  function h(t) {
    return Object(a["a"])({
      url: "create_groups"
    });
  }
  function b(t) {
    return Object(a["a"])({
      url: "get_modules_group",
      method: "post",
      data: t
    });
  }
},
}

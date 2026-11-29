export default {
  // Baseline module 6336 in js/AddeditPreReply~f71cff67.7a9e347a.js:1:4962
  "0:6336": function (e, t, r) {
  "use strict";

  r.d(t, "i", function () {
    return a;
  }), r.d(t, "b", function () {
    return i;
  }), r.d(t, "f", function () {
    return l;
  }), r.d(t, "d", function () {
    return o;
  }), r.d(t, "h", function () {
    return s;
  }), r.d(t, "a", function () {
    return c;
  }), r.d(t, "g", function () {
    return d;
  }), r.d(t, "e", function () {
    return u;
  }), r.d(t, "c", function () {
    return p;
  }), r.d(t, "j", function () {
    return m;
  });
  var n = r("a27e");
  function a() {
    return Object(n["a"])({
      url: "ticket_prereply_list"
    });
  }
  function i(e) {
    return Object(n["a"])({
      url: "add_ticket_prereply_category",
      method: "post",
      data: e
    });
  }
  function l(e) {
    return Object(n["a"])({
      url: "save_ticket_prereply_category",
      method: "post",
      data: e
    });
  }
  function o(e) {
    return Object(n["a"])({
      url: "delete_ticket_prereply_category/" + e,
      method: "delete"
    });
  }
  function s() {
    return Object(n["a"])({
      url: "add_ticket_prereply/page"
    });
  }
  function c(e) {
    return Object(n["a"])({
      url: "add_ticket_prereply",
      method: "post",
      data: e
    });
  }
  function d(e) {
    return Object(n["a"])({
      url: "save_ticket_prereply/page?id=" + e
    });
  }
  function u(e) {
    return Object(n["a"])({
      url: "save_ticket_prereply",
      method: "post",
      data: e
    });
  }
  function p(e) {
    return Object(n["a"])({
      url: "ticket_prereply/" + e + "/",
      method: "delete"
    });
  }
  function m(e) {
    return Object(n["a"])({
      url: "search_ticket_prereply",
      method: "post",
      data: e
    });
  }
},
}

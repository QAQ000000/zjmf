export default {
  // Baseline module 90ba in js/LogCleanup~f71cff67.9b6bbb2e.js:1:91
  "0:90ba": function (e, t, a) {
  "use strict";

  a.d(t, "k", function () {
    return n;
  }), a.d(t, "a", function () {
    return o;
  }), a.d(t, "i", function () {
    return i;
  }), a.d(t, "g", function () {
    return l;
  }), a.d(t, "f", function () {
    return s;
  }), a.d(t, "j", function () {
    return c;
  }), a.d(t, "h", function () {
    return u;
  }), a.d(t, "b", function () {
    return m;
  }), a.d(t, "d", function () {
    return g;
  }), a.d(t, "c", function () {
    return f;
  }), a.d(t, "e", function () {
    return d;
  });
  var r = a("a27e");
  function n(e) {
    return Object(r["a"])({
      url: "log_record/systemlog",
      params: e
    });
  }
  function o(e) {
    return Object(r["a"])({
      url: "log_record/adminlog",
      params: e
    });
  }
  function i(e) {
    return Object(r["a"])({
      url: "log_record/notifylog",
      params: e
    });
  }
  function l(e) {
    return Object(r["a"])({
      url: "log_record/emaillog",
      params: e
    });
  }
  function s(e) {
    return Object(r["a"])({
      url: "log_record/emaildetail/" + e
    });
  }
  function c(e) {
    return Object(r["a"])({
      url: "log_record/smslog",
      params: e
    });
  }
  function u(e) {
    return Object(r["a"])({
      url: "log_record/cronsystemlog",
      params: e
    });
  }
  function m(e) {
    return Object(r["a"])({
      url: "log_record/api_log",
      params: e
    });
  }
  function g(e) {
    return Object(r["a"])({
      url: "log_record/delete_log_page",
      params: e
    });
  }
  function f(e) {
    return Object(r["a"])({
      url: "log_record/affirm_delete_log_page",
      params: e
    });
  }
  function d(e) {
    return Object(r["a"])({
      url: "log_record/delete_log",
      method: "delete",
      params: e
    });
  }
},
}

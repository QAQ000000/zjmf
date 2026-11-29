export default {
  // Baseline module 26476 in js/cateManagement~f71cff67.33b6880f.js:1:94
  "0:26476": function (t, e, a) {
  "use strict";

  a.d(e, "l", function () {
    return r;
  }), a.d(e, "b", function () {
    return o;
  }), a.d(e, "d", function () {
    return i;
  }), a.d(e, "a", function () {
    return s;
  }), a.d(e, "g", function () {
    return u;
  }), a.d(e, "e", function () {
    return l;
  }), a.d(e, "m", function () {
    return c;
  }), a.d(e, "f", function () {
    return d;
  }), a.d(e, "n", function () {
    return f;
  }), a.d(e, "k", function () {
    return m;
  }), a.d(e, "j", function () {
    return p;
  }), a.d(e, "p", function () {
    return g;
  }), a.d(e, "h", function () {
    return b;
  }), a.d(e, "o", function () {
    return k;
  }), a.d(e, "i", function () {
    return h;
  });
  var n = a("a27e");
  function r(t) {
    return Object(n["a"])({
      url: "resource_party/resourcepartylist",
      params: t
    });
  }
  function o(t) {
    return Object(n["a"])({
      url: "resource_party/checkresourceparty",
      method: "post",
      data: t
    });
  }
  function i(t) {
    return Object(n["a"])({
      url: "agent/agentlist",
      params: t
    });
  }
  function s(t) {
    return Object(n["a"])({
      url: "agent/checkagent",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(n["a"])({
      url: "link_cause/list",
      method: "get",
      params: t
    });
  }
  function l(t) {
    return Object(n["a"])({
      url: "link_cause/create",
      method: "get",
      params: t
    });
  }
  function c(t) {
    return Object(n["a"])({
      url: "link_cause/add",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(n["a"])({
      url: "link_cause/edit",
      method: "get",
      params: t
    });
  }
  function f(t) {
    return Object(n["a"])({
      url: "link_cause/save",
      method: "post",
      data: t
    });
  }
  function m(t) {
    return Object(n["a"])({
      url: "link_knowledge/list",
      method: "get",
      params: t
    });
  }
  function p(t) {
    return Object(n["a"])({
      url: "link_knowledge/edit",
      method: "get",
      params: t
    });
  }
  function g(t) {
    return Object(n["a"])({
      url: "link_knowledge/save",
      method: "post",
      data: t
    });
  }
  function b(t) {
    return Object(n["a"])({
      url: "link_knowledge/create",
      method: "get",
      params: t
    });
  }
  function k(t) {
    return Object(n["a"])({
      url: "link_knowledge/add",
      method: "post",
      data: t
    });
  }
  function h(t) {
    return Object(n["a"])({
      url: "link_knowledge/delete",
      method: "delete",
      data: t
    });
  }
  e["c"] = {
    getUserListReq: function (t) {
      return n["a"].get("interflow/userMap", {
        params: t
      });
    },
    getSettingReq: function (t) {
      return n["a"].get("interflow/seting", {
        params: t
      });
    },
    setSettingReq: function (t) {
      return n["a"].post("interflow/seting", t);
    },
    managementListReq: function (t) {
      return n["a"].get("pl_index/automatic/", t);
    },
    installManagementReq: function (t) {
      return n["a"].post("pl_install", t);
    },
    managementToggleReq: function (t) {
      return n["a"].post("pl_toggle", t);
    },
    managementSettingReq: function (t) {
      return n["a"].post("pl_setting_post", t);
    },
    managementUninstallReq: function (t) {
      return n["a"].post("pl_uninstall", t);
    },
    botListReq: function (t) {
      return n["a"].get("interflow/botAccount", {
        params: t
      });
    },
    addBotReq: function (t) {
      return n["a"].post("interflow/botAccountPost", t);
    },
    delBotReq: function (t) {
      return n["a"].post("interflow/botAccountDelete", t);
    },
    botLoginReq: function (t) {
      return n["a"].post("interflow/botAccountLogin", t);
    },
    botLoginOutReq: function (t) {
      return n["a"].post("interflow/botAccountLoginOut", t);
    },
    getSelectReq: function (t) {
      return n["a"].get("interflow/funcLoadList", {
        params: t
      });
    },
    getDetailReq: function (t) {
      return n["a"].get("interflow/funcLoadContent", {
        params: t
      });
    },
    setDetailReq: function (t) {
      return n["a"].post("interflow/funcRegister", t);
    },
    getModListReq: function (t) {
      return n["a"].get("interflow/funcRegisterList", {
        params: t
      });
    },
    getKeyWordsListReq: function (t) {
      return n["a"].get("interflow/keywordList", {
        params: t
      });
    },
    getKeyWordsDeatailsReq: function (t) {
      return n["a"].get("interflow/keywordInfo", {
        params: t
      });
    },
    delKeyWordsReq: function (t) {
      return n["a"].post("interflow/keywordDel", t);
    },
    setKeyWordsReq: function (t) {
      return n["a"].post("interflow/keywordSave", t);
    },
    getInstructionReq: function (t) {
      return n["a"].get("interflow/executeMap", {
        params: t
      });
    },
    getTemplateParamsReq: function (t) {
      return n["a"].get("interflow/templateParams", {
        params: t
      });
    },
    changeKeywordsReq: function (t) {
      return n["a"].post("interflow/keywordExecuteSwitch", t);
    },
    checkBotStatusReq: function (t) {
      return n["a"].get("interflow/botCheckStatus", {
        params: t
      });
    }
  };
},
  // Baseline module a7f9 in js/cateManagement~f71cff67.33b6880f.js:1:8668
  "0:a7f9": function (t, e, a) {
  "use strict";

  var n = a("dbbd"),
    r = a.n(n);
  r.a;
},
  // Baseline module dbbd in js/cateManagement~f71cff67.33b6880f.js:1:8732
  "0:dbbd": function (t, e, a) {},
}

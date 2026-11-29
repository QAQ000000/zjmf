export default {
  // Baseline module 26476 in js/knowledgeBase~f71cff67.e99b7d18.js:1:93
  "0:26476": function (e, t, a) {
  "use strict";

  a.d(t, "l", function () {
    return s;
  }), a.d(t, "b", function () {
    return r;
  }), a.d(t, "d", function () {
    return l;
  }), a.d(t, "a", function () {
    return o;
  }), a.d(t, "g", function () {
    return i;
  }), a.d(t, "e", function () {
    return c;
  }), a.d(t, "m", function () {
    return u;
  }), a.d(t, "f", function () {
    return d;
  }), a.d(t, "n", function () {
    return f;
  }), a.d(t, "k", function () {
    return p;
  }), a.d(t, "j", function () {
    return h;
  }), a.d(t, "p", function () {
    return m;
  }), a.d(t, "h", function () {
    return g;
  }), a.d(t, "o", function () {
    return b;
  }), a.d(t, "i", function () {
    return k;
  });
  var n = a("a27e");
  function s(e) {
    return Object(n["a"])({
      url: "resource_party/resourcepartylist",
      params: e
    });
  }
  function r(e) {
    return Object(n["a"])({
      url: "resource_party/checkresourceparty",
      method: "post",
      data: e
    });
  }
  function l(e) {
    return Object(n["a"])({
      url: "agent/agentlist",
      params: e
    });
  }
  function o(e) {
    return Object(n["a"])({
      url: "agent/checkagent",
      method: "post",
      data: e
    });
  }
  function i(e) {
    return Object(n["a"])({
      url: "link_cause/list",
      method: "get",
      params: e
    });
  }
  function c(e) {
    return Object(n["a"])({
      url: "link_cause/create",
      method: "get",
      params: e
    });
  }
  function u(e) {
    return Object(n["a"])({
      url: "link_cause/add",
      method: "post",
      data: e
    });
  }
  function d(e) {
    return Object(n["a"])({
      url: "link_cause/edit",
      method: "get",
      params: e
    });
  }
  function f(e) {
    return Object(n["a"])({
      url: "link_cause/save",
      method: "post",
      data: e
    });
  }
  function p(e) {
    return Object(n["a"])({
      url: "link_knowledge/list",
      method: "get",
      params: e
    });
  }
  function h(e) {
    return Object(n["a"])({
      url: "link_knowledge/edit",
      method: "get",
      params: e
    });
  }
  function m(e) {
    return Object(n["a"])({
      url: "link_knowledge/save",
      method: "post",
      data: e
    });
  }
  function g(e) {
    return Object(n["a"])({
      url: "link_knowledge/create",
      method: "get",
      params: e
    });
  }
  function b(e) {
    return Object(n["a"])({
      url: "link_knowledge/add",
      method: "post",
      data: e
    });
  }
  function k(e) {
    return Object(n["a"])({
      url: "link_knowledge/delete",
      method: "delete",
      data: e
    });
  }
  t["c"] = {
    getUserListReq: function (e) {
      return n["a"].get("interflow/userMap", {
        params: e
      });
    },
    getSettingReq: function (e) {
      return n["a"].get("interflow/seting", {
        params: e
      });
    },
    setSettingReq: function (e) {
      return n["a"].post("interflow/seting", e);
    },
    managementListReq: function (e) {
      return n["a"].get("pl_index/automatic/", e);
    },
    installManagementReq: function (e) {
      return n["a"].post("pl_install", e);
    },
    managementToggleReq: function (e) {
      return n["a"].post("pl_toggle", e);
    },
    managementSettingReq: function (e) {
      return n["a"].post("pl_setting_post", e);
    },
    managementUninstallReq: function (e) {
      return n["a"].post("pl_uninstall", e);
    },
    botListReq: function (e) {
      return n["a"].get("interflow/botAccount", {
        params: e
      });
    },
    addBotReq: function (e) {
      return n["a"].post("interflow/botAccountPost", e);
    },
    delBotReq: function (e) {
      return n["a"].post("interflow/botAccountDelete", e);
    },
    botLoginReq: function (e) {
      return n["a"].post("interflow/botAccountLogin", e);
    },
    botLoginOutReq: function (e) {
      return n["a"].post("interflow/botAccountLoginOut", e);
    },
    getSelectReq: function (e) {
      return n["a"].get("interflow/funcLoadList", {
        params: e
      });
    },
    getDetailReq: function (e) {
      return n["a"].get("interflow/funcLoadContent", {
        params: e
      });
    },
    setDetailReq: function (e) {
      return n["a"].post("interflow/funcRegister", e);
    },
    getModListReq: function (e) {
      return n["a"].get("interflow/funcRegisterList", {
        params: e
      });
    },
    getKeyWordsListReq: function (e) {
      return n["a"].get("interflow/keywordList", {
        params: e
      });
    },
    getKeyWordsDeatailsReq: function (e) {
      return n["a"].get("interflow/keywordInfo", {
        params: e
      });
    },
    delKeyWordsReq: function (e) {
      return n["a"].post("interflow/keywordDel", e);
    },
    setKeyWordsReq: function (e) {
      return n["a"].post("interflow/keywordSave", e);
    },
    getInstructionReq: function (e) {
      return n["a"].get("interflow/executeMap", {
        params: e
      });
    },
    getTemplateParamsReq: function (e) {
      return n["a"].get("interflow/templateParams", {
        params: e
      });
    },
    changeKeywordsReq: function (e) {
      return n["a"].post("interflow/keywordExecuteSwitch", e);
    },
    checkBotStatusReq: function (e) {
      return n["a"].get("interflow/botCheckStatus", {
        params: e
      });
    }
  };
},
  // Baseline module 32bf in js/knowledgeBase~f71cff67.e99b7d18.js:1:3896
  "0:32bf": function (e, t, a) {
  "use strict";

  var n = a("bb68"),
    s = a.n(n);
  s.a;
},
  // Baseline module bb68 in js/knowledgeBase~f71cff67.e99b7d18.js:1:3960
  "0:bb68": function (e, t, a) {},
}

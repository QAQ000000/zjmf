// Baseline module 4360 in js/app~5a11b65b.94a330a1.js:1:48077
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.d(exports, "c", function () {
    return observableState;
  }), requireModule.d(exports, "b", function () {
    return observableActions;
  });
  requireModule("4160"), requireModule("159b");
  var VueModule = requireModule("2b0e"),
    VuexModule = requireModule("2f62");
  VueModule["default"].use(VuexModule["a"]);
  var observableState = VueModule["default"].observable({
      input: "",
      username: "",
      isLogin: !1,
      userInfo: {}
    }),
    observableActions = {
      setAppInput: function (e) {
        observableState.input = e;
      },
      setLogin: function (e) {
        observableState.isLogin = e;
      },
      setUserName: function (e) {
        observableState.username = e;
      },
      setUserInfo: function (e) {
        observableState.userInfo = e;
      }
    };
  exports["a"] = new VuexModule["a"].Store({
    state: {
      fileOp: "",
      adFlag: !1,
      searchQuery: {},
      addOrderInfo: {},
      flowList: {},
      billList: {},
      workList: {},
      fileGroupId: 0,
      searchObj: {},
      common: null,
      customerInfo: null,
      managerInfo: null,
      subMenu: [],
      showAside: !1,
      cancelTokenArr: [],
      isFirstVersion: !0
    },
    mutations: {
      setFileOp: function (e, t) {
        e.fileOp = t;
      },
      setAdFlag: function (e, t) {
        e.adFlag = t;
      },
      setAddOrderInfo: function (e, t) {
        e.addOrderInfo = t;
      },
      setWorkOrder: function (e, t) {
        e.workList = t;
      },
      setBill: function (e, t) {
        e.billList = t;
      },
      setFlow: function (e, t) {
        e.flowList = t;
      },
      fileGroupId: function (e, t) {
        e.fileGroupId = t;
      },
      searchQuery: function (e, t) {
        e.searchQuery = t;
      },
      adSearch: function (e, t) {
        e.searchObj = t;
      },
      getCommon: function (e, t) {
        e.common = t;
      },
      getcustomerInfo: function (e, t) {
        e.customerInfo = t;
      },
      getmanagerInfo: function (e, t) {
        e.managerInfo = t;
      },
      getsubMenu: function (e, t) {
        e.subMenu = t;
      },
      getshowAside: function (e, t) {
        e.showAside = t;
      },
      pushToken: function (e, t) {
        e.cancelTokenArr.push(t.cancelToken);
      },
      clearToken: function (e) {
        var t = e.cancelTokenArr;
        t.forEach(function (e) {
          e("路由跳转取消请求");
        }), e.cancelTokenArr = [];
      },
      setIsFirstVersion: function (e, t) {
        e.isFirstVersion = t;
      }
    },
    actions: {
      addCommon: function (e, t) {
        e.commit("getCommon", t);
      },
      addcustomerInfo: function (e, t) {
        e.commit("getcustomerInfo", t);
      },
      addmanagerInfo: function (e, t) {
        e.commit("getmanagerInfo", t);
      },
      addsubMenu: function (e, t) {
        e.commit("getsubMenu", t);
      },
      addshowAside: function (e, t) {
        e.commit("getshowAside", t);
      }
    },
    modules: {}
  });
}

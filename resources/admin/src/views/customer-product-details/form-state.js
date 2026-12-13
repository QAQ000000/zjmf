    data: function () {
      var e = this,
        t = function (t, a, r) {
          var n = e.passwordRules,
            s = Object(w["b"])(a, n.num, n.upper, n.lower, n.special);
          if (s.flag) return r();
          r(new Error(s.msg));
        },
        a = function (t, a, r) {
          var n = parseFloat(a);
          22 === n || n >= 100 && n <= 65535 ? r() : r(new Error(e.$lang.port_allow_range));
        };
      return {
        pushMsgDialogVisible: !1,
        uncertifi: "",
        passwordRules: {},
        reinstallTimer: null,
        reinstallProgress: !1,
        reinstallObj: void 0,
        crackPassVis: !1,
        reinstallVis: !1,
        distributionVis: !1,
        manualProductId: "",
        manualInfo: {
          id: void 0,
          name: ""
        },
        isManual: !1,
        dataLoading: !0,
        labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
        areaWidth: window.document.body.clientWidth > 768 ? "420px" : "200px",
        id: this.$route.query.id ? Number(this.$route.query.id) : "",
        hid: this.$route.query.hid ? Number(this.$route.query.hid) : "",
        customList: [],
        customForm: {},
        diaVisible: !1,
        uidOptions: [],
        diaformData: {
          username: "",
          transfer_uid: void 0,
          hostid: this.$route.query.hid ? Number(this.$route.query.hid) : ""
        },
        diarules: {
          transfer_uid: [],
          client_id: [],
          hostid: []
        },
        formData: {
          initiative_renew: 0,
          regdate: null,
          hostid: void 0,
          oldproductid: void 0,
          productid: void 0,
          firstpaymentamount: void 0,
          oldserverid: void 0,
          serverid: void 0,
          amount: void 0,
          auto_recalcre_curring_price: 1,
          oldnextduedate: null,
          nextduedate: void 0,
          termination_date: null,
          username: void 0,
          password: void 0,
          billingcycle: void 0,
          payment: void 0,
          promoid: void 0,
          dedicatedip: void 0,
          assignedips: void 0,
          domainstatus: [],
          overideautosuspend: 0,
          overidesuspenduntil: null,
          auto_terminate_end_cycle: !1,
          auto_terminate_reason: void 0,
          notes: void 0,
          configoption: [],
          customfield: [],
          other: void 0,
          domain: "",
          ns1: "",
          ns2: "",
          port: void 0,
          upstream_cost: void 0
        },
        regdateCus: void 0,
        nextduedateCus: void 0,
        crackFromRules: {
          password: [{
            required: !0,
            validator: t,
            trigger: "blur"
          }]
        },
        rules: {
          regdate: [{
            required: !0,
            message: this.$lang.select_order_time,
            trigger: "change"
          }],
          hostid: [{
            required: !0,
            message: this.$lang.enter_host_ID,
            trigger: "blur"
          }],
          oldproductid: [{
            required: !0,
            message: this.$lang.enter_product_ID,
            trigger: "blur"
          }],
          productid: [{
            required: !0,
            message: this.$lang.enter_new_product_ID,
            trigger: "blur"
          }],
          firstpaymentamount: [],
          oldserverid: [{
            required: !0,
            message: this.$lang.enter_old_server_ID,
            trigger: "blur"
          }],
          serverid: [],
          amount: [],
          oldnextduedate: [{
            required: !0,
            message: this.$lang.select_old_expiry_time,
            trigger: "change"
          }],
          nextduedate: [{
            required: !0,
            message: this.$lang.enter_next_expire_date,
            trigger: "blur"
          }],
          termination_date: [],
          username: [],
          password: [],
          billingcycle: [{
            required: !0,
            message: this.$lang.select_payment_period,
            trigger: "change"
          }],
          payment: [{
            required: !0,
            message: this.$lang.select_payment,
            trigger: "change"
          }],
          promoid: [],
          dedicatedip: [{
            required: !1,
            message: this.$lang.enter_IP_address,
            trigger: "blur"
          }],
          assignedips: [],
          domainstatus: [],
          overidesuspenduntil: [],
          auto_terminate_reason: [],
          notes: [],
          configoption: [],
          customfield: [],
          other: []
        },
        billingcycleOptions: [],
        paymentOptions: [],
        promoidOptions: [],
        productidOptions: [],
        domainstatusOptions: [],
        hasProduct: !1,
        noProductMsg: "",
        serverOptions: [],
        configArray: [],
        dcim: {
          server_group: []
        },
        dcimId: 0,
        productType: "",
        rescueDialogFormVisible: !1,
        rescueForm: {
          id: this.$route.query.hid ? Number(this.$route.query.hid) : "",
          system: 1
        },
        isCrack: !1,
        crackRest: [],
        crackPassObj: {
          id: this.$route.query.hid ? Number(this.$route.query.hid) : "",
          password: "",
          user: "",
          other_user: 0
        },
        crackRules: {
          password: [{
            required: !0,
            validator: t,
            trigger: "blur"
          }]
        },
        dcimAssignDialog: !1,
        dcimTableData: [],
        total: 0,
        search: {
          id: this.$route.query.hid ? Number(this.$route.query.hid) : "",
          page: 1,
          limit: Number(localStorage.getItem("limit")) || 50,
          search: void 0,
          group: void 0,
          status: void 0
        },
        statusOptions: [{
          value: 1,
          label: this.$lang.free,
          color: "black"
        }, {
          value: 2,
          label: this.$lang.due,
          color: "red"
        }, {
          value: 3,
          label: this.$lang.normal,
          color: "green"
        }, {
          value: 4,
          label: this.$lang.fault,
          color: "orange"
        }, {
          value: 5,
          label: this.$lang.preassemble,
          color: "black"
        }, {
          value: 6,
          label: this.$lang.lock,
          color: "orange"
        }],
        server_groupOptions: [],
        statusColor: {
          1: "black",
          2: "red",
          3: "green",
          4: "orange",
          5: "black",
          6: "orange"
        },
        svg: 0,
        os: "",
        reasonTypeOpitons: [],
        pauseForm: {
          reason_type: void 0,
          reason_type_custom: void 0,
          reason: void 0,
          func: "suspend"
        },
        pauseDialogVisible: !1,
        progress: 100,
        isFinish: !1,
        powerStatus: "",
        reInstallOsInfo: {
          host_data: void 0,
          dcim: void 0
        },
        isReloadSystem: !1,
        showSubType: !0,
        showDisk: !1,
        hintStr: "",
        reinstallRules: {
          systemVal: [{
            required: !0,
            message: this.$lang.please_select_system_selection
          }],
          versionsVal: [{
            required: !0,
            message: this.$lang.select_system_version
          }],
          port: [{
            required: !0,
            message: this.$lang.port_not_empty
          }],
          rootPass: [{
            validator: t,
            trigger: "blur"
          }]
        },
        systemArray: [],
        versionsArray: [],
        diskArray: [],
        advanced: [],
        rowItem: {},
        osname: "",
        reloadSystemData: {
          notes: "",
          domain: "",
          ID: "",
          sum: "",
          advIp: "",
          systemVal: "",
          versionsVal: "",
          rootPass: "",
          port: "",
          subareaType: "0",
          disk: ""
        },
        submitLoading: !1,
        timer: null,
        reinstallOsName: "",
        operationName: this.$lang.reinstall_the_system,
        operationStepInfo: "",
        preWindow: null,
        billList: [],
        billTotal: 0,
        billSearch: {
          uid: Number(this.$route.query.id),
          page: 1,
          limit: Number(localStorage.getItem("limit")) || 50,
          order: "id",
          sort: "desc",
          hostid: this.$route.query.hid ? Number(this.$route.query.hid) : ""
        },
        ticketList: [],
        ticketTotal: 0,
        ticketSearch: {
          uid: Number(this.$route.query.id),
          page: 1,
          limit: Number(localStorage.getItem("limit")) || 50,
          order: "id",
          sort: "desc",
          hostid: this.$route.query.hid ? Number(this.$route.query.hid) : ""
        },
        createLoading: !1,
        suspendLoading: !1,
        unsuspendLoading: !1,
        terminateLoading: !1,
        onLoading: !1,
        offLoading: !1,
        rebootLoading: !1,
        bmcLoading: !1,
        kvmLoading: !1,
        ikvmLoading: !1,
        module_buttons: [],
        reinstallDialog: !1,
        osArr: [],
        osReinstallFrom: {
          port: 22,
          osSelected: []
        },
        osReinstallRules: {
          port: [{
            required: !0,
            message: this.$lang.enter_port_number
          }, {
            validator: a,
            trigger: "blur"
          }]
        },
        osSvg: 1,
        powerInfo: {
          msg: this.$lang.unknown,
          des: this.$lang.unknown,
          status: ""
        },
        powerLoading: !1,
        PowerStatusTimer: null,
        agreeOff: !1,
        crackDialog: !1,
        crackFrom: {
          password: ""
        },
        errorMsg: "",
        proPending: "",
        proColor: "#333",
        renewShow: !1,
        cycleInit: "",
        osSelectedSvg: 0,
        suspendDialog: !1,
        suspendFrom: {
          reason: ""
        },
        applyInterfaceDis: !0,
        sendMsgVisible: !1,
        msgOptions: [],
        emailOptions: [],
        sendMsgformData: {
          msgid: void 0,
          msgtype: 0,
          emaid: void 0,
          ematype: 0,
          id: Number(this.$route.query.id),
          hid: 0
        },
        sendMsgrules: {
          msgid: [{
            required: !1,
            message: this.$lang.please_choose,
            trigger: "change"
          }],
          emaid: [{
            required: !1,
            message: this.$lang.please_choose,
            trigger: "change"
          }]
        },
        product: {},
        zjmf_api: {
          name: ""
        },
        upstream_host: {},
        pageData: {
          host_data: {}
        },
        renewDialogVis: !1,
        renewUseCredit: 1,
        btnLoading: !1,
        refundVis: !1,
        refundTableData: [{
          invoice_id: 10010,
          amount: 10,
          type_zh: "ddd"
        }],
        refundFormData: {
          plan: "",
          amount: ""
        },
        delLoading: !1,
        autoXfDis: !1,
        info_msg: "",
        rescueCloudVisible: !1,
        rescueCloudForm: {
          id: "",
          func: "rescue_system",
          system: "",
          temp_pass: "",
          agree: ""
        },
        cloudRescue: {
          temp_pass: [{
            required: !0,
            message: this.$lang.please_enter_password,
            trigger: "blur"
          }],
          agree: [{
            required: !0,
            message: this.$lang.moreInterface10 + this.$lang.agree_forced_shutdown,
            trigger: "blur"
          }, {
            validator: function (t, a, r) {
              !0 === a ? r() : r(new Error(e.$lang.moreInterface10 + e.$lang.agree_forced_shutdown));
            },
            trigger: "blur"
          }]
        }
      };
    },

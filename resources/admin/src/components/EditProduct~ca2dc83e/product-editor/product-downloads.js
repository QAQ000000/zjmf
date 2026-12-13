    h = {
      data: function () {
        return {
          loading: !1,
          groupData: {
            select: [],
            selectno: []
          },
          defaultProps: {
            children: "child",
            label: "name"
          }
        };
      },
      created: function () {
        this.getProductDown();
      },
      mounted: function () {},
      methods: {
        handleNodeClick: function (e) {
          0 === e.parentid || this.addFile(e);
        },
        addFile: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function r() {
            var c, a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return t.loading = !0, c = {
                    id: t.$route.query.id,
                    adddl: e.id
                  }, r.next = 4, Object(o["A"])(c);
                case 4:
                  if (a = r.sent, n = a.data, 200 === n.status) {
                    r.next = 10;
                    break;
                  }
                  return t.$message.error(n.msg), t.loading = !1, r.abrupt("return");
                case 10:
                  t.$message.success(n.msg), t.getProductDown(), t.loading = !1;
                case 13:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        delFile: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function r() {
            var c, a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return t.loading = !0, c = {
                    id: t.$route.query.id,
                    remdl: e.id
                  }, r.next = 4, Object(o["A"])(c);
                case 4:
                  if (a = r.sent, n = a.data, 200 === n.status) {
                    r.next = 10;
                    break;
                  }
                  return t.$message.error(n.msg), t.loading = !1, r.abrupt("return");
                case 10:
                  t.$message.success(n.msg), t.getProductDown(), t.loading = !1;
                case 13:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        getProductDown: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, c;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["v"])(e.$route.query.id);
                case 2:
                  r = t.sent, c = r.data, e.groupData = c.data;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      computed: {},
      watch: {}
    },

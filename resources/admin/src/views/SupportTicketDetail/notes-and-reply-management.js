        onRemarkEditorReady: function (t) {},
        onRemarkEditorBlur: function () {},
        onRemarkEditorFocus: function () {},
        onRemarkEditorChange: function () {},
        addTicketNoteHandleClick: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, e.next = 3, Object(l["a"])({
                    id: t.id,
                    content: t.remarkContent
                  });
                case 3:
                  a = e.sent, r = a.data, t.$message.success(r.msg), 200 === r.status && (t.getTicketDetail(), t.remarkContent = ""), t.btnLoading = !1;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getAddPageInfoList: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r, n, s, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return a = {
                    tid: t.$route.query.tid
                  }, e.next = 3, Object(l["j"])(a);
                case 3:
                  r = e.sent, n = r.data, 200 === n.status ? (t.dptidOptions = n.data.department, t.formData.username = null === (s = n.data) || void 0 === s ? void 0 : s.client.username, t.formData.uid = null === (i = n.data) || void 0 === i ? void 0 : i.client.id, t.uidOptions = n.data.client, t.flagOptions = n.data.client) : t.$message.error(n.msg);
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        submitForm: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.formData.id = Number(t.id), t.btnLoading = !0, e.next = 4, Object(l["h"])(t.$qs.stringify(t.formData));
                case 4:
                  a = e.sent, r = a.data, 200 === r.status ? (t.$message.success(r.msg), t.getTicketDetail(), t.getAddPageInfoList(), t.getStatus()) : t.$message.error(r.msg), t.btnLoading = !1;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        editReplayHandleClick: function (t, e, a) {
          var r = this,
            n = this.replyList;
          this.replyList = [], (n || []).forEach(function (e) {
            "edit" === a ? e.id === t ? e.showInfo = !1 : e.showInfo = !0 : "cancel" === a && (e.showInfo = !0), r.replyList.push(e);
          }), this.content = this.$safeEditorHtml(e);
        },
        editTicketReplyHandleClick: function (t, e) {
          var a = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var n, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(l["i"])({
                    id: t,
                    content: a.content,
                    type: e
                  });
                case 2:
                  n = r.sent, s = n.data, 200 === s.status ? (a.$message.success(a.$lang.save_successfully), a.getTicketDetail()) : a.$message.error(s.msg);
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        deleteTicketReply: function (t, e) {
          var a = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
            var n, s, i, o;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  if ("r" !== e) {
                    r.next = 8;
                    break;
                  }
                  return r.next = 3, Object(l["e"])({
                    id: t
                  });
                case 3:
                  n = r.sent, s = n.data, 200 === s.status ? a.getTicketDetail() : a.$message.warning(s.msg), r.next = 14;
                  break;
                case 8:
                  if ("n" !== e) {
                    r.next = 14;
                    break;
                  }
                  return r.next = 11, Object(l["d"])({
                    id: t
                  });
                case 11:
                  i = r.sent, o = i.data, 200 === o.status ? a.getTicketDetail() : a.$message.warning(o.msg);
                case 14:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
        replyIconHandleClick: function () {
          this.activeName = "addReplyTab";
        },
        showAttachment: function (t) {
          window.open("http://" + t);
        },
        downAttachment: function (t, e, a) {
          var r = this;
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            var s, i;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(l["g"])({
                    id: t,
                    type: e,
                    index: a
                  });
                case 2:
                  s = n.sent, i = s.data, 200 !== i.status ? r.$message.error(i.msg) : open(i.data.filename);
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },

      getTicketData: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, Object(g["g"])(e.ticketSearch);
              case 2:
                if (a = t.sent, r = a.data, 200 === r.status) {
                  t.next = 9;
                  break;
                }
                return e.$message.error(r.msg), t.abrupt("return", !1);
              case 9:
                e.ticketList = r.data.ticket_data, e.ticketTotal = r.data.meta.total;
              case 11:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      ticketChangeSort: function (e) {
        "descending" === e.order ? (this.ticketSearch.order = e.prop, this.ticketSearch.sort = "desc") : (this.ticketSearch.order = e.prop, this.ticketSearch.sort = "asc"), this.getTicketData();
      },
      handleTicketSizeChange: function (e) {
        this.ticketSearch.page = 1, this.getTicketData();
      },

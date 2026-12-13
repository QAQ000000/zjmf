      async getTicketData() {
        const {data} = await (0, g.g)(this.ticketSearch);
        if (data.status !== 200) {
          this.$message.error(data.msg);
          return false;
        }
        this.ticketList = data.data.ticket_data;
        this.ticketTotal = data.data.meta.total;
      },
      ticketChangeSort: function (e) {
        "descending" === e.order ? (this.ticketSearch.order = e.prop, this.ticketSearch.sort = "desc") : (this.ticketSearch.order = e.prop, this.ticketSearch.sort = "asc"), this.getTicketData();
      },
      handleTicketSizeChange: function (e) {
        this.ticketSearch.page = 1, this.getTicketData();
      },

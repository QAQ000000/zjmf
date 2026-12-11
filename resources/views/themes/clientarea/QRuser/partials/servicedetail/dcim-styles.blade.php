<style>
  .server_header_box {
    height: auto;
    background-image: linear-gradient(87deg, #4d83ff 0%, #3656ff 100%);
    border-radius: 15px;
    padding: 20px 25px;
    color: #ffffff;
  }

  .left_wrap_btn {
    display: inline-block;
    width: 80px;
    height: 20px;
    background-color: #5f88fe;
    box-shadow: 0px 6px 14px 2px rgba(6, 31, 179, 0.26);
    border-radius: 4px;
    color: #ffffff;
    text-align: center;
    border: none;
  }

  .custom-button {
    background-color: #6f87fc;
    box-shadow: 0px 6px 14px 2px rgba(6, 31, 179, 0.26);
    border-radius: 4px;
    font-size: 12px;
    color: #fff;
    border: none;
  }

  .box_left_wrap {
    border-left: 1px solid rgba(255, 255, 255, 0.25);
    min-height: 74px;
  }

  .aibiao a {
    width: 100%;
    height: 100%;
    display: inline-block;
  }

  @media screen and (max-width: 1367px) {
    .form-control {
      width: 46%;
    }

    .server_header_box {
      height: auto;
    }

    .power_box {
      max-width: 300px;
    }

    .left_wrap_btn {
      width: 60px !important;
    }

    .bottom-box {
      margin-top: 3rem !important;
    }

    .osbox {
      max-width: 150px;
    }
  }

  @media screen and (max-width: 976px) {
    .server_header_box {
      height: auto;
      padding: 20px;
      margin-top: 10px;
    }

    .domain,
    .box_left_wrap {
      margin-bottom: 20px;
      border-left: none;
    }

    .power_box {
      margin-bottom: 20px;
    }
  }

  .tuxian {
    cursor: pointer;
  }

  .tuxian:hover {
    color: rgba(224, 224, 224, 0.877);
  }

  .alarm {
    display: inline-block;
    font-size: 12px;
    cursor: pointer;
    color: #495057;
    font-weight: 300;
  }

  .fr {
    float: right;
  }

  .restall-btn {
    border-radius: 25px;
    margin-left: 20px;
  }

  .login-info-icon {
    color: #5f88fe;
  }

  .dc {
    color: #5f88fe
  }

  .rsb {
    height: 20px;
    padding: 0px 10px;
  }

  .mg-0 {
    margin: 0;
  }

  .plr-0 {
    padding-left: 0px;
    padding-right: 0px;
    margin-bottom: 0;
  }

  #copyIPContent:hover {
    color: #FCA426
  }

  #copyOneIp:hover {
    color: #FCA426
  }

  .text-nowrap {
    text-overflow: ellipsis;
    white-space: nowrap;
    overflow: hidden;
  }

  .text-right {
    text-align: right;
  }

  .pre-money-box {
    background: url("@themeAsset('assets/legacy-default/images/money.png')") no-repeat;
    background-position-x: right;
    background-position-y: bottom;
  }

  .w-75 {
    width: 75% !important;
  }

  .ll-flex {
    display: flex;
    align-items: center;
    justify-content: space-between;
  }

  .xf-bg {
    display: none;
    position: absolute;
    background: var(--qr-color-surface, #fff);
    padding: 10px 15px;
    border-radius: 4px;
    top: -40px;
    left: 0px;
    box-shadow: var(--qr-shadow-overlay, 0 3px 5px rgba(0, 28, 144, .21));
    font-size: 12px;
  }

  .xf-bg-text {
    color: var(--qr-color-text, #333);
    word-break: break-all;
  }

  .xf-bg-text > span {
    color: var(--qr-color-danger, #e31519);
  }

  .flex-wrap {
    display: flex !important;
    flex-flow: wrap;
  }

  .configuration-btn-down {
    width: 100%;

    text-align: center;
    line-height: 36px;
    color: #5F88FE;
  }

  .configuration-btn-down::after {
    content: '';
    display: inline-block;
    width: 8px;
    height: 8px;
    margin-left: 8px;
    background-color: transparent;
    transform: rotate(225deg);
    border: 1px solid #5F88FE;
    border-bottom: none;
    border-right: none;
    transform-origin: 2px;
    transition: all .2s;
  }

  .configuration-btn-down.isClick::after {
    transform: rotate(45deg);
  }
</style>

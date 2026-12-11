<style type="text/css">
    .card {
    margin-bottom: 22px;
    border: 0px solid #f1f2f3;
    position: relative;
    display: -ms-flexbox;
    display: flex;
    -ms-flex-direction: column;
    flex-direction: column;
    min-width: 0;
    word-wrap: break-word;
    background-clip: border-box;
    border: 1px solid rgba(0,0,0,.125);
    }
    .card-body-info {
    display: flex;
    align-items: center;
    background-image: url(../);
    background-position: 110px 14px;
    background-repeat: no-repeat;
    background-size: auto 100%;
    padding: 1.5rem;
    }
    .funds-items {
    display: flex;
    align-items: center;
    width: 100%;
    }
    .funds-item-info {
    width: 30%;
    display: flex;
    }
    .avatar-md {
    width: 48px;
    height: 48px;
    }
    .avatar {
    border-radius: 50%;
    overflow: hidden;
    }
    .text-muted {
    color: #6c757d!important;
    }
    .d-block {
    display: block!important;
    }
    .funds-item-other {
    display: flex;
    width: 70%;
    }
    .card .card-body a, .clientarea-home .card .card-body a:hover {
    text-decoration: none;
    }
    .funds-item {
    flex: 1;
    padding: 0px 20px;
    font-size: 28px;
    color: #000;
    cursor: pointer;
    text-decoration: none;
    border-left: 1px solid #e6e8ee;
    }
    .funds-item-header {
    font-size: 12px;
    color: var(--qr-color-muted, #888);
    line-height: 1.5;
    }
    .funds-item .funds-num {
    font-family: TCloudNumber;
    }
    .mr-2, .mx-2 {
    margin-right: 0.5rem!important;
    }
    @media (max-width: 800px){
    .card-body-info {
    background-image: none;
    }
    .funds-items {
    flex-direction: column;
    }
    .funds-item-info {
    width: 100%;
    display: flex;
    border-bottom: 1px solid #e8e9f0;
    }
    .funds-item-other {
    width: 100%;
    display: grid;
    grid-gap: 0rem;
    grid-template-columns: repeat(2, auto);
    }
    .funds-item {
    width: 100%;
    font-size: 18px;
    padding: 1rem 1.5rem 1rem 0;
    border-left: none;
    border-bottom: 1px solid #e8e9f0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    }
    }
</style>

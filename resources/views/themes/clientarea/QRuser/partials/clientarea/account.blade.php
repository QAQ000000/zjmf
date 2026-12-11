<section class="col-md-12 col-xl-12">
                <x-qruser.card class="card-body">
                    <h4 class="card-title mb-4">{{ $Lang['billinfo'] ?? '' }}</h4>
                    <div class="d-flex h100p">
                        <div class="d-flex flex-column align-items-center justify-content-center flex1">
                            <div class="w-100 h-100 d-flex justify-content-center" id="balanceCharts"></div>
                        </div>
                        <div class="d-flex flex-column justify-content-center flex1">
                            <span class="d-inline-flex fz-12 text-black-50 mb-2">{{ $Lang['records_of_consumption'] ?? '' }}</span>
                            <span class="d-inline-flex fz-14 text-black-80">{{ $Lang['consumption_this_month'] ?? '' }}：{{ $ClientArea['index']['intotal'] ?? '' }}</span>
                            <span class="d-inline-flex fz-12 text-black-50 mt-4 mb-2">{{ $Lang['order_records'] ?? '' }}</span>
                            <span class="d-inline-flex fz-14 text-black-80">{{ $Lang['unpaid'] ?? '' }}：{{ $ClientArea['index']['invoice_unpaid'] ?? '' }}</span>
@if(($ClientArea['index']['allow_recharge'] ?? null) == '1')
                            <x-qruser.button href="/addfunds" class="mt-5 w-50">{{ $Lang['recharge'] ?? '' }}</x-qruser.button>
@endif
                        </div>
                    </div>
                </x-qruser.card>
            </section>

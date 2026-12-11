<section class="col-md-12 col-xl-12">
                <x-qruser.card class="card-body">
                    <h4 class="card-title mb-4">{{ $Lang['daiban'] ?? '' }}</h4>
                    <div class="user-center_product_grid justify-content-around align-items-center zddbsx mt-3 mb-2">
                        <a class="std-1" href="service?groupid=340">
                            <div class="text-center text-warning">{{ $ClientArea['product_num_day_7'] ?? '' }}</div>
                            <span>{{ $Lang['7day'] ?? '' }}</span>
                        </a>
                        <a class="std-1" href="service?groupid=340">
                            <div class="text-center text-warning">{{ $ClientArea['product_num_day_30'] ?? '' }}</div>
                            <span>{{ $Lang['30day'] ?? '' }}</span>
                        </a>
                        <a class="std-2" href="service?groupid=340">
                            <div class="text-center text-warning">{{ $ClientArea['product_money_day_30'] ?? '' }}</div>
                            <span>{{ $Lang['30day2'] ?? '' }}</span>
                        </a>
                    </div>
                </x-qruser.card>
            </section>

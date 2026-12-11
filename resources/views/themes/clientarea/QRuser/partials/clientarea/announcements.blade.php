<section class="col-md-12 col-xl-12">
                <x-qruser.card class="card-body">
                    <h4 class="card-title mb-4">{{ $Lang['products_launched_all'] ?? '' }}</h4>
                    <div class="user-center_product_grid user-center_product_grid-d mt-3 mb-2" style="overflow-y: auto;width:100%">
@foreach(($ClientArea['index']['host_nav'] ?? []) as $list)
                        <a href="service?groupid=340" class="user-center_product">
                            <span>
                                <i class="bx bxs-grid-alt"></i>
                                {{ $list['groupname'] ?? '' }}                            </span>
                            <span>({{ $list['count'] ?? '' }})</span>
                        </a>
@endforeach
                    </div>
                </x-qruser.card>
            </section>

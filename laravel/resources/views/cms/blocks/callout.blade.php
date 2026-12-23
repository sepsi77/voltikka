@if ($block['style'] === 'stance')
    <p class="mr-stance">{{ $block['title'] }}</p>
    @isset($block['markdown'])
        <div class="vk-lr-text cms-flow">{{ $context->flow($block['markdown']) }}</div>
    @endisset
@elseif ($block['style'] === 'advice')
    <div class="mr-advice">
        <p class="mr-caps mr-caps--fox">Neuvomme</p>
        <p class="mr-stance">{{ $block['title'] }}</p>
        @isset($block['markdown'])
            <div class="mr-advice-text cms-flow">{{ $context->flow($block['markdown']) }}</div>
        @endisset
    </div>
@else
    <div class="mr-cases">
        <div>
            <h3 @class(['mr-case-title', 'mr-case-title--warn' => $block['style'] === 'warning'])>@if ($block['style'] === 'warning')<span aria-hidden="true">! </span>@endif{{ $block['title'] }}</h3>
            @isset($block['markdown'])
                <div class="mr-case-text cms-flow">{{ $context->flow($block['markdown']) }}</div>
            @endisset
        </div>
    </div>
@endif

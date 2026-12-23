@isset($block['title'])
    <h3 class="vk-lr-steps-title">{{ $block['title'] }}</h3>
@endisset
<ol class="vk-lr-steps">
    @foreach ($block['items'] as $item)
        @php($step = isset($item['live']) ? $widgets->step($item['live']) : ['title' => $item['title'], 'text' => $context->inline($item['text'])])
        <li class="vk-lr-step">
            <span class="vk-lr-step-num" aria-hidden="true">{{ $loop->iteration }}</span>
            <p class="vk-lr-step-body"><strong class="vk-lr-step-title">{{ $step['title'] }}</strong> <span>{{ $step['text'] }}</span></p>
        </li>
    @endforeach
</ol>

<div class="holiday-atmosphere" aria-hidden="true">
    <div class="holiday-snow holiday-snow-far"></div>
    <div class="holiday-snow holiday-snow-near"></div>
    <canvas class="holiday-weather" data-holiday-weather></canvas>
    @for($spark = 0; $spark < 12; $spark++)
        <span class="holiday-spark" style="--sx: {{ 5 + ($spark * 19) % 90 }}%; --sy: {{ 6 + ($spark * 29) % 80 }}%; --delay: {{ $spark % 5 * -.8 }}s">✦</span>
    @endfor
</div>

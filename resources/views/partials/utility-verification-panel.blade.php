<aside class="utility-verification-panel" aria-labelledby="utility-welcome-title">
    <span class="utility-eyebrow">YOUR WORLD. ALL TOGETHER.</span>
    <span class="utility-verification-art" aria-hidden="true">@include('partials.public-profile-icon',['icon'=>'spark'])</span>
    <div><h2 id="utility-welcome-title">One small step.<br>A world of possibility.</h2><p>Your links, your business and your next hello. Together in a workspace that feels like you.</p></div>
    <div class="utility-feature-preview" aria-hidden="true"><span>@include('partials.public-profile-icon',['icon'=>'person']) Your page</span><span>@include('partials.public-profile-icon',['icon'=>'shop']) Your business</span><span>@include('partials.public-profile-icon',['icon'=>'connect']) Your connections</span></div>
    <a class="utility-panel-link" href="{{ route('product') }}">Explore MyGee @include('partials.workspace-icon',['icon'=>'arrow'])</a>
</aside>

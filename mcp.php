<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$dv = data_version();
page_start('智能体接入 · ' . SITE_NAME, '把西夏文查询能力交给你的智能体（MCP）：lookup_hanzi / get_tangut_character / export_name_seal，附配置与边界。', '/mcp');
?>
<article class="about">
  <p class="breadcrumb"><a href="/">查询</a> <span class="sep">///</span> MCP</p>

  <section>
    <div class="seclabel"><span>01 交给你的智能体</span><span class="rule"></span></div>
    <p>本站数据可作为 <strong>MCP</strong>（Model Context Protocol）服务接入你的智能体（如 Claude Code / Claude Desktop），让它直接查西夏文，而非仅浏览网页。</p>
  </section>

  <section>
    <div class="seclabel"><span>02 工具</span><span class="rule"></span></div>
    <table class="tiers">
      <thead><tr><th>工具</th><th>入参</th><th>返回</th></tr></thead>
      <tbody>
        <tr><td>lookup_hanzi</td><td>hanzi（1–4 字）</td><td>西夏文候选（多候选为常态，tier P0–P3）</td></tr>
        <tr><td>get_tangut_character</td><td>tangut（字符或 U+XXXX）</td><td>码位 / 拟音 / 义项 / LFW 编号 / 出处</td></tr>
        <tr><td>export_name_seal</td><td>name（1–8 字）</td><td>姓名竖排印章式 SVG data URI</td></tr>
      </tbody>
    </table>
    <p>数据版本 <strong><?= h($dv) ?></strong>；多候选为常态，须向用户转述义项差异，tier 为自动分层近似。</p>
  </section>

  <section>
    <div class="seclabel"><span>03 配置</span><span class="rule"></span></div>
    <p class="status">接入端点开放中——当前可用的是站内 REST API <code>GET /api/v1/lookup?char=青</code>（见 <a href="/llms.txt">llms.txt</a>）。</p>

    <h3 class="focus-h">stdio（数据内嵌）</h3>
    <pre class="code">npx tangutlab-mcp</pre>

    <h3 class="focus-h">Claude Code 配置</h3>
    <pre class="code" id="cfg-stdio">{
  "mcpServers": {
    "tangutlab": { "command": "npx", "args": ["tangutlab-mcp"] }
  }
}</pre>
    <div class="row-actions"><button class="btn pill" type="button" data-copy="cfg-stdio">复制配置</button></div>

    <h3 class="focus-h">托管 HTTP 端点</h3>
    <pre class="code">POST https://tangutlab-api.&lt;account&gt;.workers.dev/mcp</pre>
  </section>

  <section>
    <div class="seclabel"><span>04 边界</span><span class="rule"></span></div>
    <p>西夏文与汉字非一一对应，多候选为常态；tier 为自动分层近似，不能作为学术定论。释义文字版权归原出版社，引用须注明出处。</p>
  </section>

  <p class="backlinks"><a href="/">回首页查询</a></p>
</article>
<script>
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) return;
    var t = document.getElementById(b.getAttribute('data-copy'));
    if (!t) return;
    var txt = t.textContent;
    function ok() { b.textContent = '已复制'; setTimeout(function () { b.textContent = '复制配置'; }, 1500); }
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = txt; document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); ok(); } catch (e) {}
      document.body.removeChild(ta);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(txt).then(ok, fallback); }
    else fallback();
  });
})();
</script>
<?php
page_end();

# 「番汉合时掌中珠」Skill 封装规划方案

> 面向人类用户的智能体（Claude Code / Claude Desktop / Codex / OpenCode / Trae / Hermes 等）
> 评估日期：2026-12-09 ｜ 数据版本：2026.11.0 ｜ 状态：规划稿

---

## 1. 背景与现状评估

### 1.1 已有能力（实测确认）

| 资产 | 现状 |
|---|---|
| Web 应用 | https://voue.cn ，含查询 / 笔画 / 词组 / 文献 / MCP / 关于 六个栏目 |
| MCP 接入页 | https://voue.cn/mcp ，文档完整：工具说明 + 5 种客户端配置模板 + 边界声明 |
| MCP 端点 | `POST https://tangutlab-api.tangutlab-api.workers.dev/mcp`（Streamable HTTP，免鉴权） |
| MCP 工具 | `lookup_hanzi`（汉字 1–4 字 → 西夏文候选，tier P0–P3）、`get_tangut_character`（西夏字或 U+XXXX → 码位/拟音/义项/LFW 编号/出处）、`export_name_seal`（姓名 1–8 字 → 竖排印章 SVG data URI） |
| stdio 包 | `npx tangutlab-mcp` 官宣"发布中，暂不可用" |
| 边界声明 | 多候选常态；tier 为自动分层近似、非学术定论；释义文字版权归原出版社、引用须注明出处 |

### 1.2 实测发现的问题

1. **workers.dev 可访问性风险（高优先级）**
   本环境（及典型企业代理/沙箱网络）对 `*.workers.dev` 的 TLS 握手被上游代理拦截（curl exit 35，SSL_ERROR_SYSCALL），同环境访问 `voue.cn` 正常。
   **影响**：端点绑死在 workers.dev，一部分用户的智能体会直接连不上。
   **建议**：在 voue.cn 的 nginx 上增加同域反向代理（如 `https://voue.cn/api/mcp → workers.dev/mcp`），skill 与文档默认写主域端点，workers.dev 作为备用。

2. **MCP 协议层对模型不友好**
   Streamable HTTP 要求 POST JSON-RPC、`Accept: application/json, text/event-stream`、`Mcp-Session-Id` 会话头管理、SSE 帧解析。让模型每次手写这套握手，出错率不可忽视，需要脚本封装。

3. **"边界"只写在网页上，没写进智能体的上下文**
   多候选要转述义项差异、tier 不能当定论、引用须注明出处——这三条是产品口径，但模型看不见网页，必须由 Skill 注入。

### 1.3 差距分析：为什么需要 Skill

MCP 只给智能体"手"，Skill 给"脑"。四个具体缺口：

| 缺口 | 后果 |
|---|---|
| 触发缺失 | 用户问"'李'的西夏文怎么写 / 给我做个西夏文名字印章"，未接工具的智能体根本不会想到；接了 MCP 的也可能不知道 `export_name_seal` 能做印章 |
| 用法缺失 | 多候选只报第一个；把 tier P0 说成"标准答案"；引用释义不注出处 |
| 产物形态 | `export_name_seal` 返回 SVG data URI，模型需要被教"存成 .svg 文件交付"，而非贴一长串 URI |
| 配置摩擦 | 普通人类用户手改 `.mcp.json` / `config.toml` 门槛高；Skill 是"拷个文件夹就能用"，且不依赖 MCP 客户端支持 |

**结论：Skill 与 MCP 是互补分层，不是替代——MCP 管协议与传输，Skill 管策略、话术与触发。**

---

## 2. 目标与受众

- **目标**：让任何主流编码/桌面智能体装一个文件夹后，能"想到、查对、讲清、交付"西夏文查询能力。
- **受众**：
  - A. 用 Claude Code / Codex / OpenCode / Trae 等支持 SKILL.md 的智能体的开发者与爱好者（主力）；
  - B. 用 Claude Desktop / claude.ai 等仅支持 MCP 或 Agent Skills zip 的普通用户（次要，沿用现有 `/mcp` 配置模板）。
- **非目标**：不做学术定论背书；不做鉴权/付费体系（公益属性，见风险节）。

---

## 3. 方案选型

| 方案 | 形态 | 优点 | 缺点 | 结论 |
|---|---|---|---|---|
| A. 纯指令 Skill | 仅 SKILL.md，模型用 curl 直连 | 零依赖、当天发布 | 模型手写 JSON-RPC 偶尔出错；SSE 解析不稳 | 作为降级通道保留 |
| **B. Skill + 辅助脚本（推荐）** | SKILL.md + `scripts/tangut.sh` | 调用稳定、输出裁剪成模型友好格式；bash 几乎无处不在 | 需要可执行权限 | **P0 采用** |
| C. Skill + stdio MCP | npm 包 + skill | 协议最正规 | 依赖 npm 包上线（未完成）、客户端 MCP 配置门槛仍在 | P2 升级路径 |

方案 B 的运行时序：Skill（何时用、怎么讲）→ 脚本（握手/会话/解析）→ Workers API（数据）。

---

## 4. Skill 详细设计

### 4.1 目录结构

```text
tangut-dictionary/
├── SKILL.md                 # 策略层，<500 行，渐进披露
├── scripts/
│   └── tangut.sh            # 封装 JSON-RPC 握手 / session / SSE 解析 / 重试
└── references/
    ├── data-notes.md        # tier 体系详解、字段口径、示例输出
    └── copyright.md         # 释义版权声明全文与引用规范
```

### 4.2 SKILL.md frontmatter（决定触发的关键一行）

```yaml
---
name: tangut-dictionary
description: Query Tangut script (西夏文) via the 番汉合时掌中珠 API. Invoke when the user asks about 西夏文/Tangut characters, translating names into Tangut, Tangut readings or meanings, or generating a Tangut seal SVG.
---
```

要点：
- description ≤ 200 字符，"做什么 + 何时触发"双要素齐全；
- 正文英文为主（模型理解最稳），触发词覆盖中英：西夏文、夏文、掌中珠、Tangut、西夏字、名字印章；
- 触发场景写全：单字查询、姓名转西夏文、拟音/义项查询、印章生成、文献核对。

### 4.3 SKILL.md 正文骨架（拟定）

```markdown
# Tangut Dictionary (番汉合时掌中珠)

## When to use
- 用户提到西夏文 / Tangut / 夏汉字典 / 名字转西夏文 / 西夏文印章时使用本技能。
- 不要用于普通话/其他古文字查询。

## How to query
优先使用脚本（免握手）：
  scripts/tangut.sh lookup <汉字1-4>
  scripts/tangut.sh char <西夏字或U+XXXX>
  scripts/tangut.sh seal <姓名1-8>            # 输出存为 .svg 文件交付
无脚本环境时用 curl 直连（JSON-RPC 示例见 references/data-notes.md）。

## How to report（硬性话术规范）
1. 多候选是常态：必须逐条转述义项差异，禁止只报第一个候选。
2. tier（P0–P3）是自动分层近似：话术必须标注"自动分层，非学术定论"。
3. 引用释义文字必须注明出处（原出版社）。
4. export_name_seal 结果保存为 .svg 文件交付，不要内联 data URI。

## Boundaries
- 西夏文与汉字非一一对应；本工具是近似检索，不是翻译器。
- 详见 references/copyright.md。
```

### 4.4 `scripts/tangut.sh` 接口设计

```text
用法:
  tangut.sh lookup <hanzi>          # lookup_hanzi，输出候选列表（tier、义项摘要）
  tangut.sh char <tangut|U+XXXX>    # get_tangut_character，输出码位/拟音/义项/LFW/出处
  tangut.sh seal <name> [outfile]   # export_name_seal，解码 data URI 写入 .svg
  tangut.sh doctor                  # 冒烟自检：initialize + tools/list + 一次 char 调用

行为:
- 端点优先级: $TANGUT_MCP_URL 环境变量 > https://voue.cn/api/mcp > workers.dev 兜底
- 自动处理: initialize → notifications/initialized → tools/call，Mcp-Session-Id 复用
- Accept 头同时带 application/json 与 text/event-stream，兼容两种响应帧
- 输出裁剪: 只打印 result.content，剥掉 JSON-RPC 信封；错误时打印 code+message
- 幂等可重入: 每次调用独立会话（无状态，便于模型随机调用）
```

### 4.5 references 内容规划

- `data-notes.md`：tier P0–P3 的含义与使用口径；三个工具的字段字典；2–3 组完整的请求/响应示例（含 SSE 帧形态）；数据版本号与更新地址。
- `copyright.md`：释义文字版权归原出版社的声明全文；引用格式示例（"释义引自《番汉合时掌中珠》×× 版"）；可商用/可转载边界。

---

## 5. 分发矩阵与安装方式

| 客户端 | 安装方式 | 备注 |
|---|---|---|
| Claude Code | 拷贝到 `~/.claude/skills/tangut-dictionary/`（全局）或项目 `.claude/skills/` | 主力场景 |
| Trae | 拷贝到 `.trae/skills/tangut-dictionary/` | 工作区级 |
| Codex / OpenCode / Hermes | 按各自 skill 目录放置 | 提供安装脚本自动检测 |
| Claude Desktop / claude.ai | 沿用现有 `/mcp` 五套配置模板；Agent Skills zip 上传作为试验 | 已有资产，不重复造 |
| 不支持 skill 的智能体 | `/mcp` 页的 MCP 配置兜底 | 双通道并存 |

配套动作：
1. GitHub 公开仓库（单仓库：skill + 脚本 + 文档 + 安装脚本）。
2. voue.cn 导航栏新增「Skill」页，对齐现有 `/mcp` 页的信息架构：工具介绍 → 安装方式（clone 为主）→ 边界声明。
3. 安装方式优先级：`git clone` > 下载 zip > 一键脚本（`curl | sh` 需提示信任风险，可选提供）。
4. 版本策略：SKILL.md frontmatter 增加 `metadata.version`（对齐数据版本 2026.11.0），仓库打 tag。

---

## 6. 路线图

| 阶段 | 内容 | 验收标准 |
|---|---|---|
| **P0（可当天发布）** | 仓库初始化；SKILL.md + `tangut.sh` + references；README 三种安装方式；voue.cn「Skill」页上线 | 在可联网环境 `tangut.sh doctor` 全绿；Claude Code 装入后自然语言触发成功 |
| **P1** | 多客户端安装脚本；claude.ai Agent Skills zip；示例用例集（取名 / 印章 / 教学 3 个端到端案例）；同域反代端点上线 | 三类客户端各完成一次真实触发 |
| **P2** | npm stdio 包上线后，脚本升级为"优先 MCP 配置、回退 HTTP"双通道；SKILL.md 增加 MCP 模式说明 | 两种通道输出一致 |
| **P3** | Worker 日志回流（调用量、工具分布、错误率）；按数据迭代 description 与话术；建立数据版本与 skill 版本的同步发布流程 | 有量化看板；季度迭代节奏 |

---

## 7. 风险与对策

| 风险 | 等级 | 对策 |
|---|---|---|
| workers.dev 被部分网络拦截（已实测发生） | 高 | 同域反代端点；脚本内置端点优先级与兜底；`doctor` 子命令暴露连通性问题 |
| 公益服务被 Skill 放大调用量 | 中 | Worker 侧加缓存（同参数命中）与基础限流；SKILL.md 写"批量查询请合并为一次多字请求" |
| 模型把 tier 说成学术定论 / 漏掉出处 | 中 | 话术规范写成 SKILL.md 硬指令；references 提供标准引用句式 |
| 释义版权 | 中 | `copyright.md` 单独成文；站点与 skill 双处声明 |
| 跨客户端 skill 目录规范不一致 | 低 | 安装脚本检测；README 明确各客户端路径以官方文档为准 |
| 工具 schema 变更导致脚本失配 | 低 | `doctor` 冒烟；脚本对 `tools/list` 结果做宽容解析 |

---

## 8. 附录

### 8.1 MCP 调用协议速查（脚本实现依据）

```bash
# 1) initialize（响应头取 Mcp-Session-Id）
curl -s -D headers.txt -X POST "$ENDPOINT" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-03-26","capabilities":{},"clientInfo":{"name":"tangut-skill","version":"1.0"}}}'

# 2) notifications/initialized（带 session 头，无响应体）
# 3) tools/call
curl -s -X POST "$ENDPOINT" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -H "Mcp-Session-Id: $SESSION" \
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"lookup_hanzi","arguments":{"hanzi":"李"}}}'
```

注意：`Accept` 必须同时含 `text/event-stream`，响应可能是 SSE 帧（`data: {...}` 行），脚本需剥帧取 JSON。

### 8.2 P0 验收清单

- [ ] `tangut.sh doctor` 在公网环境通过（initialize / tools/list / 三工具各一次真实调用）
- [ ] SKILL.md 装入 Claude Code 与 Trae 后，用"这个字的西夏文怎么写""给我做个西夏文名字印章"两句自然语言各触发一次
- [ ] 多候选场景下模型输出包含义项差异转述 + "自动分层"话术 + 出处标注
- [ ] `seal` 子命令产出的 .svg 可直接在浏览器打开
- [ ] voue.cn「Skill」页与 GitHub 仓库互相链接，版本号一致

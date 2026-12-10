# 第三方组件与素材许可声明（THIRD-PARTY NOTICES）

本文件列出「云途智航旅行社管理系统」开源包中随附的第三方代码、库与图片素材及其许可。
**本系统自身的源代码采用 MIT 许可证（见 [LICENSE](LICENSE)），文档采用 CC BY 4.0（见 [docs/LICENSE-DOCS](docs/LICENSE-DOCS)）；下列第三方组件与素材的著作权及许可归原权利人所有，不适用本系统的 MIT / CC BY 许可。**

---

## 一、第三方 JavaScript 库

### 1. jQuery JavaScript Library v1.4a2

- 文件：`public/js/imgjs/jquery-1.4a2.min.js`
- 著作权：Copyright (c) 2009 John Resig
- 许可：**Dual licensed under the MIT or GPL Version 2 licenses**（MIT 或 GPLv2 双许可，使用方可任选其一）
- 官网：https://jquery.com/
- 说明：该版本为较早的 1.4 alpha 版本，仅用于兼容现有前台页面；如在生产环境使用，建议升级到受支持的 jQuery 版本并自行评估安全补丁。

### 2. jQuery KinSlideshow Plugin v1.2.1

- 文件：`public/js/imgjs/jquery.KinSlideshow-1.2.1.min.js`
- 类型：jQuery 图片轮播插件（KinSlideshow）
- 许可：原文件未附带标准开源许可证全文，文件头为中文说明（早期免费插件）。
- 声明：该插件的著作权归原作者所有。本系统仅以“随附、未修改”的方式保留该文件用于历史页面兼容；**若您的项目需要明确的商用授权或合规保证，请联系原作者确认授权条款，或替换为许可清晰的现代轮播组件（如 Swiper、Slick 等）。**

### 3. 自研前端脚本（非第三方）

以下脚本为本系统自行编写，随 MIT 许可证发布：

- `public/js/richeditor.js`：本地离线轻量富文本编辑器（无外网依赖）。
- `public/assets/js/banner.js`、`public/assets/js/hero-carousel.js`：首页横幅/轮播交互。
- `public/css/` 下的 `front.css`、`index.css`、`main.css`、`responsive.css`、`css.css`、`ctstour.css`、`dhcombobox.css` 等样式文件。

---

## 二、图片与媒体素材

### 1. Pixabay 授权图片（共 179 张，来源可追溯）

开源 demo 中通过 **Pixabay API**（https://pixabay.com/）获取并下载到 `public/uploads/` 的图片共 **179 张**（对应 179 条流水记录、177 个唯一 Pixabay 图片 ID、133 位作者），全部适用 **Pixabay Content License**（https://pixabay.com/service/license-summary/）：

| 用途 | 数量 | 本地目录 |
|---|---:|---|
| 首页导航悬浮弹层图 | 150 | `public/uploads/navflyout/navimg/` |
| 线路封面图 | 24 | `public/uploads/tour/` |
| 首页五宫格小图 | 5 | `public/uploads/banner/` |

- **许可要点**：可免费用于商业与非商业用途，无需向 Pixabay 或作者支付费用；不得将图片本身作为独立素材转售、分发，不得用于违法或有损他人权益的用途；具体以 Pixabay 官方最新许可条款为准。
- **完整明细清单**：[`docs/Pixabay图片使用清单.csv`](docs/Pixabay图片使用清单.csv)（179 行，含 Pixabay 图片 ID、作者名与作者 ID、原始页面 URL、原图 URL、标签、许可类型、本地相对路径、文件大小、MIME、SHA256、用途与位置、获取时间、在用状态）。该清单为后台「图片使用记录」（`image_usage_log` 表）于 2026-12-09 导出的公开脱敏快照；系统运行后仍可在后台查看实时流水。
- **作者署名**：Pixabay Content License 不强制要求署名，但本项目保留上述作者与来源 URL 清单作为良好实践与追溯凭证；如您在二次分发时希望额外署名，可直接引用该 CSV 中的作者与原始页面链接。
- **使用提示**：Pixabay 许可不替代对图片中可识别人物肖像、商标、私有财产或地标权利的审查；若图片含上述元素并用于商业宣传，部署者应自行评估并取得必要授权。这些图片为**演示数据素材**，正式商用时建议替换为自行拍摄、购买或明确授权的图片。

### 2. AI 生成与自研演示图片（除 Pixabay 图片外的其余图片）

除上一节 Pixabay 图片外，本开源包附带的其余演示图片（含第 3 节的 8 张国旗图标）均由作者 **ChiangBow 使用 AI 图像生成工具制作，或为自研占位/品牌素材**，作者在法律允许范围内就该等素材主张权利，并随本系统代码（MIT）与文档（CC BY 4.0）一并发布。范围包括但不限于：

- 首页主 Banner：`public/uploads/banner/home_banner_1.jpg` ~ `home_banner_10.jpg`，以及 `public/uploads/navflyout/home_banner_1.jpg`；
- 首页板块模板图：`public/images/home/tpl_gn_ffpe.jpg`、`tpl_gw_tqr4.jpg`、`tpl_qz_visa.jpg`、`tpl_zy_kv6a.jpg`；
- 定制旅游页头图 `public/images/custom_hero.jpg`、默认线路封面 `public/images/default_tour_cover.png`；
- 演示 Logo、Favicon、二维码：`public/images/Logo.png`、`public/uploads/logo/`、`public/uploads/favicon/`、`public/uploads/qrcode/` 下的图片；
- 签证/目的地国旗图标：`public/uploads/flags/` 下 8 张（详见第 3 节）。

> **AI 生成内容合规提示**：AI 生成内容的可版权性、训练数据与输出物的权利归属在不同司法辖区存在差异；AI 生成图中若包含可识别的真实人物、商标、受保护作品元素或特定地标，部署者在商用前应自行审核，必要时替换为自有或已明确授权的素材。作者按“现状（AS IS）”提供该等 AI 生成素材，不对其第三方权利瑕疵作担保。Logo、Favicon、二维码等为**演示占位**，正式部署时应替换为部署者自有的品牌标识与真实联系方式。

### 3. 国旗图标（AI 生成演示素材）

- 目录：`public/uploads/flags/`（澳大利亚、加拿大、法国、意大利、新加坡、西班牙、英国、美国共 8 张国旗 PNG，用于签证/目的地展示）。
- 性质：这 8 张国旗图标由作者 **ChiangBow 使用 AI 图像生成工具重新生成**（2026-12-10 替换原占位小图），属于本系统的 AI 生成演示素材，随本系统代码（MIT）与文档（CC BY 4.0）一并发布；AI 生成内容的合规提示同第 2 节。
- 提示：国旗为国家/地区的标准化标识，AI 生成图案可能存在细节偏差，正式商用前建议核对图案准确性，或替换为许可清晰的标准图标库（如采用 MIT 许可的 flag-icons）/自行设计的素材。

### 4. 运行期上传目录中的用户图片

- 目录：`public/uploads/`（logo、favicon、线路图、导航图、合同附件、会员上传等）。
- 性质：该目录同时包含开源 demo 种子数据（Pixabay 授权图 + AI 生成/自研演示图，含 8 张 AI 国旗，见上）与系统运行期用户上传内容。**真实部署后由站点运营者、会员上传的图片、合同与证件，其版权、肖像权与个人信息合规责任由上传者/运营者自行承担**，不在本开源许可范围内；部署者应在备份与对外分发时注意脱敏与权限控制。

---

## 三、运行环境与服务端依赖（不随包分发，仅作说明）

本系统为原生 PHP（无 Composer 依赖），运行所需的以下环境/组件由部署者自行安装，其许可分别适用各自条款：

- PHP 8.0+（PHP License）；
- SQLite（公有领域）或 MySQL 5.7+（GPL/商业许可，依 Oracle 条款）；
- 可选：phpStudy / Nginx / Apache 等 Web 服务器与面板；
- 可选：SMTP 邮件服务、Pixabay API、短信服务等第三方云服务（各自服务条款）。

---

## 四、免责声明

本开源包按“现状（AS IS）”提供，作者 ChiangBow 不对第三方组件、图片素材的授权合规性作任何明示或默示担保。使用方在二次分发或商用前，应自行核对上述第三方组件与素材的最新许可，并在必要时取得相应授权。因使用第三方素材产生的任何版权或合规争议，由使用方自行承担。

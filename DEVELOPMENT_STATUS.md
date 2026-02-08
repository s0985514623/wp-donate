# WP Donate 插件开发状态

## ✅ 已完成的功能

### 1. 数据库结构
- ✅ 更新 `DBCREATE.md`，添加统编字段和失败原因字段
- ✅ 创建 `Database\Migration` 类，自动创建所有数据表
- ✅ 支持数据库版本管理和升级

### 2. 数据模型
- ✅ `Models\Donation`：捐款记录 CRUD 操作
- ✅ `Models\Payment`：付款记录管理
- ✅ 支持查询、筛选、统计等功能

### 3. 设置页面
- ✅ `Admin\Settings`：完整设置页面
  - ✅ 表单拦截设置
  - ✅ 蓝新金流配置（商店代号、Hash Key、Hash IV、环境模式、Return URL、Notify URL）
  - ✅ 页面 URL 设置（感谢页面、失败页面）
  - ✅ 邮件通知设置（管理员 Email）
  - ✅ 权限设置（可查看报表和明细表的角色）
  - ✅ REST API 端点（获取/保存表单字段映射）

### 4. 表单处理
- ✅ `Forms\FluentFormsHandler`：表单字段映射和数据收集
  - ✅ 表单字段映射功能
  - ✅ 数据提取和验证
  - ✅ 创建捐款记录
  - ✅ 统编字段处理
  - ✅ 支持多种字段类型（姓名、Email、金额、日期、统编等）

### 5. 付款处理
- ✅ `Payment\NewebPayAPI`：蓝新金流集成
  - ✅ 付款创建
  - ✅ 回调处理（服务器端和用户返回）
  - ✅ 失败原因记录
  - ✅ 状态更新
  - ✅ 数据加密/解密

### 6. PDF 生成
- ✅ `PDF\PDFGenerator`：PDF 收据生成
  - ✅ 模板填充
  - ✅ 文件存储（按年月目录）
  - ✅ 媒体库链接
  - ✅ 收据编号生成
  - ⚠️ 需要安装 FPDI 库（已在 composer.json 中添加）

### 7. 邮件发送
- ✅ `Email\EmailSender`：邮件通知系统
  - ✅ 付款成功通知（给捐款者）
  - ✅ 管理员通知（新捐款）
  - ✅ 收据邮件（PDF 附件）
  - ✅ 重试机制

### 8. 报表功能
- ✅ `Admin\Reports`：报表系统
  - ✅ REST API 端点
  - ✅ 日/周/月报表
  - ✅ 自定义日期范围
  - ✅ 数据聚合（总金额、笔数、人数、平均金额）
  - ✅ 权限检查

### 9. 明细表功能
- ✅ `Admin\DonationDetails`：捐款明细表
  - ✅ 数据列表 API
  - ✅ 多条件筛选（日期、金额、状态、付款方式、收据状态、姓名、Email）
  - ✅ CSV 导出（可配置列）
  - ✅ 导出日志记录
  - ✅ 批次寄信功能
  - ✅ 手动生成 PDF 功能
  - ✅ 手动发送收据功能
  - ✅ 重新发送收据功能
  - ✅ 权限检查（管理员可导出，其他角色只能查看）

### 10. PDF 模板管理
- ✅ `Admin\PDFTemplate`：PDF 模板管理
  - ✅ 模板上传功能
  - ✅ 字段定位设置（REST API）
  - ✅ 模板激活/停用

### 11. 错误通知
- ✅ `Utils\ErrorNotifier`：错误通知系统
  - ✅ PDF 生成失败通知
  - ✅ 邮件发送失败通知
  - ✅ 付款处理失败通知
  - ✅ 自动发送邮件给管理员

### 12. 感谢页面处理
- ✅ `FrontEnd\ThankYouPage`：感谢页面和失败页面处理
  - ✅ 参数接收（POST/GET）
  - ✅ 数据准备（捐款信息、收据信息、失败原因）
  - ✅ 前端数据传递

### 13. 权限管理
- ✅ `Utils\Capabilities`：自定义权限系统
  - ✅ `wp_donate_view_reports` 权限
  - ✅ `wp_donate_view_details` 权限
  - ✅ 自动分配给管理员角色

## 📋 文件结构

```
wp-donate/
├── inc/classes/
│   ├── Admin/
│   │   ├── Settings.php          ✅ 设置页面
│   │   ├── Reports.php           ✅ 报表功能
│   │   └── DonationDetails.php   ✅ 明细表功能
│   ├── Database/
│   │   └── Migration.php         ✅ 数据库迁移
│   ├── Email/
│   │   └── EmailSender.php       ✅ 邮件发送
│   ├── Forms/
│   │   └── FluentFormsHandler.php ✅ 表单处理
│   ├── Models/
│   │   ├── Donation.php          ✅ 捐款模型
│   │   └── Payment.php          ✅ 付款模型
│   ├── PDF/
│   │   └── PDFGenerator.php      ✅ PDF 生成
│   ├── Payment/
│   │   └── NewebPayAPI.php       ✅ 蓝新金流 API
│   └── Bootstrap.php             ✅ 核心启动类
├── DBCREATE.md                    ✅ 数据库结构文档
├── REQUIREMENTS_CONFIRMED.md      ✅ 需求确认文档
└── composer.json                  ✅ 依赖配置（已添加 FPDI）
```

## 🔧 REST API 端点

### 报表相关
- `GET /wp-donate/v1/reports/data` - 获取报表数据

### 明细表相关
- `GET /wp-donate/v1/donations` - 获取捐款列表
- `POST /wp-donate/v1/donations/export` - 导出 CSV
- `POST /wp-donate/v1/donations/batch-email` - 批次寄信
- `POST /wp-donate/v1/donations/{donation_id}/generate-pdf` - 手动生成 PDF
- `POST /wp-donate/v1/donations/{donation_id}/send-receipt` - 手动发送收据
- `POST /wp-donate/v1/donations/{donation_id}/resend-receipt` - 重新发送收据

### PDF 模板相关
- `GET /wp-donate/v1/pdf-template` - 获取活动模板
- `POST /wp-donate/v1/pdf-template/upload` - 上传模板
- `POST /wp-donate/v1/pdf-template/mapping` - 保存字段定位

### 表单字段映射
- `GET /wp-donate/v1/forms/{form_id}/schema` - 获取表单结构
- `GET /wp-donate/v1/forms/{form_id}/mapping` - 获取字段映射
- `POST /wp-donate/v1/forms/{form_id}/mapping` - 保存字段映射

### 蓝新金流
- `POST /wp-donate/v1/newebpay/callback` - 服务器回调
- `GET /wp-donate/v1/newebpay/return` - 用户返回

## ⚠️ 待完成的工作

### 1. 前端开发
- [x] 报表页面 React 组件（折线图显示）✅
- [x] 明细表页面 React 组件（表格、筛选、导出）✅
- [x] 设置页面表单字段映射 UI（已在 PHP 中实现）✅
- [x] PDF 模板上传和字段定位 UI（JavaScript 坐标定位）✅
- [x] 支付跳转功能（自动提交支付表单）✅

### 2. 功能完善
- [x] PDF 生成功能（FPDI 库集成）✅
- [x] 错误通知机制（邮件通知管理员）✅
- [x] 自定义 capability 的创建和分配 ✅
- [x] 感谢页面和失败页面的参数接收和显示 ✅
- [x] PDF 模板管理（上传、字段定位设置）✅
- [x] 手动生成/发送 PDF 功能 ✅
- [x] 重新发送收据功能 ✅
- [x] 批次寄信功能 ✅
- [x] 支付跳转功能 ✅

### 3. 测试与验证（建议进行）
- [ ] PDF 生成功能实际测试（需要上传 PDF 模板并测试生成）
- [ ] 支付流程端到端测试（表单提交 → 蓝新支付 → 回调处理）
- [ ] 邮件发送功能测试（付款成功、新捐款通知、PDF 收据）
- [ ] 报表数据准确性验证
- [ ] CSV 导出功能测试
- [ ] 批次寄信功能测试
- [ ] 权限控制测试

## 🚀 下一步工作建议

1. **安装依赖**
   ```bash
   composer install
   ```

2. **前端开发**
   - 创建报表页面的 React 组件
   - 创建明细表页面的 React 组件
   - 实现表单字段映射设置 UI

3. **功能测试**
   - 测试表单提交流程
   - 测试付款回调处理
   - 测试 PDF 生成
   - 测试邮件发送

4. **文档完善**
   - 用户使用手册
   - 开发者文档
   - API 文档

## 📝 注意事项

1. **FPDI 库**：PDF 生成功能需要 FPDI 库，已在 `composer.json` 中添加，运行 `composer install` 即可安装。

2. **权限管理**：目前使用 WordPress 角色进行权限控制，后续可以添加自定义 capability。

3. **前端开发**：所有后端 API 已就绪，可以开始前端开发。

4. **错误处理**：所有错误都会记录到 WordPress 日志，建议添加错误通知邮件功能。

## 🔗 相关文档

- `DBCREATE.md` - 数据库结构定义
- `REQUIREMENTS_CONFIRMED.md` - 需求确认文档
- `REQUIREMENTS_FINAL_CHECK.md` - 最终需求检查

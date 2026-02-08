# 捐款系統資料表結構設計（嚴格版，給 AI 讀）
> 範圍：僅包含 `wp_donations` / `wp_donation_payments` / `wp_donation_receipts` / `wp_donation_templates`  
> 目標：支援 Fluent Forms → 藍新金流付款 → 付款成功回呼 → 產生 PDF 收據 → 寄送（寄送紀錄本版不含）→ 後台報表/查詢  
> 注意：本文件是「規格」，請依規格實作，避免擅自增減欄位與改名。

---

## 0. 全域規範（必須遵守）
1. **資料庫引擎與字元集**
   - Engine：InnoDB
   - Charset：utf8mb4
2. **時間儲存規範**
   - 所有 `DATETIME` 欄位皆存「站台時間（WP timezone）」或「UTC」，二擇一並全站一致（本規格不強制你選哪個，但實作必須統一）。
3. **金額儲存規範**
   - `amount` 一律使用 `INT UNSIGNED`，代表「貨幣最小單位」：
     - TWD：以「元」儲存
     - 若未來需要小數：改用「分/cents」或另立規格（本版先以 TWD 元為主）
4. **狀態欄位（status）必須使用白名單值**
   - 不得任意寫入其他字串
5. **多次付款嘗試**
   - 同一筆 `donation` 允許存在多筆 `payment`（例如刷卡失敗重刷、ATM/超商延遲付款）
6. **報表時間以付款成功時間為準**
   - 報表（每日/每週/每月）以 `wp_donations.donation_date` 聚合
   - `created_at` 只表示資料建立時間（表單送出/建立捐款紀錄），不可作為報表主要時間

---

## 1. 資料表清單與關聯（嚴格）
- `wp_donations`：捐款主表（1 筆捐款 1 筆主資料）
- `wp_donation_payments`：金流交易/回呼事件（1 筆捐款 → N 筆付款事件）
- `wp_donation_receipts`：收據/PDF（1 筆捐款 → 0..N 筆收據，預設期望 1）
- `wp_donation_templates`：PDF 模板（1 模板 → N 收據）

關聯約束：
- `wp_donation_payments.donation_id` 必須 FK → `wp_donations.id`
- `wp_donation_receipts.donation_id` 必須 FK → `wp_donations.id`
- `wp_donation_receipts.template_id` 必須 FK → `wp_donation_templates.id`

刪除行為：
- 刪除 donation 時，相關 payments / receipts 必須一起刪除（ON DELETE CASCADE）
- 刪除 template 時，不建議 cascade 刪收據；本版採 **限制刪除** 或改為人工處理（見 templates 建表）

---

## 2. `wp_donations`（捐款主表）
### 2.1 欄位規格（不可更名）
| 欄位 | 型別 | NULL | 預設值 | 說明（中文註解） |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | NO | - | 主鍵，自動遞增 |
| donation_no | VARCHAR(32) | NO | - | 系統內部捐款編號（必須唯一），例：DN20260203-000123 |
| site_id | BIGINT UNSIGNED | NO | 1 | 多站/多專案預留欄位，單站固定 1 |
| form_id | BIGINT UNSIGNED | NO | - | Fluent Forms 的表單 ID |
| entry_id | BIGINT UNSIGNED | YES | NULL | Fluent Forms 的送出紀錄 ID（若能取得則填） |
| donor_name | VARCHAR(100) | NO | - | 捐款人姓名（用於收據與後台列表） |
| donor_email | VARCHAR(191) | NO | - | 捐款人 Email（191 為索引安全長度） |
| tax_id | VARCHAR(8) | YES | NULL | 統編（非必填，8碼） |
| amount | INT UNSIGNED | NO | - | 捐款金額（TWD 以元儲存） |
| currency | CHAR(3) | NO | 'TWD' | 幣別代碼（預設 TWD） |
| donation_date | DATETIME | NO | - | 付款成功時間（報表主要依據） |
| status | VARCHAR(20) | NO | - | 捐款狀態（白名單，見 2.2） |
| purpose | VARCHAR(191) | YES | NULL | 捐款用途/活動名稱/方案（可用於分類報表） |
| note | TEXT | YES | NULL | 內部備註（不輸出到收據） |
| user_id | BIGINT UNSIGNED | YES | NULL | WP 使用者 ID（登入捐款可填） |
| ip | VARBINARY(16) | YES | NULL | 捐款者 IP（支援 IPv4/IPv6，binary 格式） |
| user_agent | VARCHAR(255) | YES | NULL | User-Agent（除錯/風控用） |
| created_at | DATETIME | NO | - | 建立時間（表單送出/建立捐款紀錄時間） |
| updated_at | DATETIME | NO | - | 更新時間（每次更新此筆捐款資料都要刷新） |

### 2.2 `status` 白名單（嚴格）
`wp_donations.status` 僅允許以下值：
- `pending`：已建立捐款，但尚未付款成功
- `paid`：付款成功
- `failed`：付款最終失敗（或逾期未付款）
- `refunded`：已退款
- `cancelled`：使用者取消/系統取消

> 實作注意：狀態寫入前必須驗證白名單；不得寫入其他值。

### 2.3 索引規格（必須建立）
- UNIQUE `uq_donation_no` (`donation_no`)
- INDEX `idx_donation_date` (`donation_date`)
- INDEX `idx_status_date` (`status`, `donation_date`)
- INDEX `idx_donor_email` (`donor_email`)
- INDEX `idx_tax_id` (`tax_id`)
- INDEX `idx_form_date` (`form_id`, `donation_date`)

---

## 3. `wp_donation_payments`（金流交易/回呼事件）
### 3.1 欄位規格（不可更名）
| 欄位 | 型別 | NULL | 預設值 | 說明（中文註解） |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | NO | - | 主鍵，自動遞增 |
| donation_id | BIGINT UNSIGNED | NO | - | 對應捐款主表 ID（FK） |
| provider | VARCHAR(20) | NO | 'newebpay' | 金流提供者（固定值：newebpay） |
| merchant_order_no | VARCHAR(50) | NO | - | 商店訂單編號（送給藍新，對帳主鍵之一，必須可追溯） |
| trade_no | VARCHAR(50) | YES | NULL | 藍新交易序號（成功後通常有值） |
| payment_type | VARCHAR(30) | YES | NULL | 付款方式（信用卡/ATM/超商等，依藍新回傳） |
| amount | INT UNSIGNED | NO | - | 本次交易金額（理論上應等於 donations.amount） |
| currency | CHAR(3) | NO | 'TWD' | 幣別代碼（預設 TWD） |
| status | VARCHAR(20) | NO | - | 交易狀態（白名單，見 3.2） |
| paid_at | DATETIME | YES | NULL | 付款成功時間（僅 status=paid 時必填） |
| failure_reason | TEXT | YES | NULL | 付款失敗原因（包含藍新金流回傳的原始錯誤碼） |
| raw_request | LONGTEXT | YES | NULL | 原始回呼 payload（必須脫敏或加密後存放） |
| created_at | DATETIME | NO | - | 建立時間（建立交易/收到回呼時） |

### 3.2 `status` 白名單（嚴格）
`wp_donation_payments.status` 僅允許以下值：
- `created`：已建立交易資料（準備導轉）
- `redirected`：已導轉到藍新付款頁
- `paid`：付款成功
- `failed`：付款失敗
- `expired`：逾期（ATM/超商未在期限內付款）
- `refunded`：已退款（若有退款流程）

### 3.3 關聯與一致性規則（嚴格）
1. 當某筆 payment `status` 變為 `paid`：
   - 必須更新 `wp_donations.status = 'paid'`
   - 必須更新 `wp_donations.donation_date = paid_at`（或等於金流回傳之付款時間）
2. 若 payment `status` 為 `failed/expired`：
   - 不得直接覆蓋 donations 為 failed，除非判定為「最終失敗」（例如超過期限且無其他付款嘗試）
3. 同一 `donation_id` 允許多筆 payment
   - 但 `provider + merchant_order_no` 必須唯一

### 3.4 索引規格（必須建立）
- UNIQUE `uq_provider_merchant` (`provider`, `merchant_order_no`)
- INDEX `idx_donation_id` (`donation_id`)
- INDEX `idx_trade_no` (`trade_no`)
- INDEX `idx_status_paidat` (`status`, `paid_at`)

---

## 4. `wp_donation_receipts`（收據/PDF）
### 4.1 欄位規格（不可更名）
| 欄位 | 型別 | NULL | 預設值 | 說明（中文註解） |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | NO | - | 主鍵，自動遞增 |
| donation_id | BIGINT UNSIGNED | NO | - | 對應捐款主表 ID（FK） |
| receipt_no | VARCHAR(50) | NO | - | 收據編號（必須唯一，依單位規則生成） |
| template_id | BIGINT UNSIGNED | NO | - | 使用的 PDF 模板 ID（FK） |
| pdf_url | TEXT | YES | NULL | 產出後 PDF 的儲存位置（URL 或相對路徑） |
| pdf_hash | CHAR(64) | YES | NULL | PDF 檔案 hash（用於驗證/避免重複產生） |
| status | VARCHAR(20) | NO | - | 收據狀態（白名單，見 4.2） |
| generated_at | DATETIME | YES | NULL | PDF 產生時間（status=generated/sent 時應有值） |
| sent_at | DATETIME | YES | NULL | 收據寄送時間（status=sent 時必填） |
| created_at | DATETIME | NO | - | 建立時間 |

### 4.2 `status` 白名單（嚴格）
`wp_donation_receipts.status` 僅允許以下值：
- `pending`：等待產生 PDF
- `generated`：PDF 已產出
- `sent`：已寄送
- `void`：作廢（退款或其他原因作廢收據）

### 4.3 一致性規則（嚴格）
1. donation 未 `paid` 前，不應將 receipt 標記為 `generated/sent`
2. 當 receipt `status` 改為 `sent`：
   - `sent_at` 必須填入寄送時間
3. 若發生退款：
   - 可將 receipt 標記 `void`（是否一定 void 依財務規則另定，但本表需支援）

### 4.4 索引規格（必須建立）
- UNIQUE `uq_receipt_no` (`receipt_no`)
- INDEX `idx_donation_id` (`donation_id`)
- INDEX `idx_status_created` (`status`, `created_at`)

---

## 5. `wp_donation_templates`（PDF 模板）
### 5.1 欄位規格（不可更名）
| 欄位 | 型別 | NULL | 預設值 | 說明（中文註解） |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | NO | - | 主鍵，自動遞增 |
| name | VARCHAR(191) | NO | - | 模板名稱（後台顯示用） |
| file_id | BIGINT UNSIGNED | NO | - | WP attachment id（PDF 檔案） |
| mapping_json | LONGTEXT | NO | - | 欄位座標設定 JSON（頁碼/x/y/字體/大小等） |
| is_active | TINYINT(1) | NO | 1 | 是否啟用（停用代表不可再用於新收據） |
| created_at | DATETIME | NO | - | 建立時間 |
| updated_at | DATETIME | NO | - | 更新時間 |

### 5.2 `mapping_json` 格式規範（嚴格）
- 必須為合法 JSON
- 必須包含以下 key（至少）：
  - `donor_name`
  - `amount`
  - `date`
  - `email`
- 每個欄位 object 必須包含：
  - `page`（從 1 開始）
  - `x`（數值）
  - `y`（數值）
  - `size`（數值）

範例（示意）：
```json
{
  "donor_name": { "page": 1, "x": 120, "y": 520, "size": 12, "font": "NotoSansTC" },
  "amount":     { "page": 1, "x": 120, "y": 490, "size": 12 },
  "date":       { "page": 1, "x": 120, "y": 460, "size": 12, "format": "Y-m-d" },
  "email":      { "page": 1, "x": 120, "y": 430, "size": 10 }
}
````

### 5.3 刪除規則（嚴格）

* 不建議刪除 templates（避免歷史收據無法追溯）
* 若要刪除：

  * 建議改為 `is_active=0` 停用
  * 實作層應避免真的 DELETE
* 因此 templates 不設 ON DELETE CASCADE 到 receipts（避免誤刪大量歷史收據）

### 5.4 索引規格（必須建立）

* INDEX `idx_active` (`is_active`)

---

## 6. MySQL 建表 SQL（嚴格，照抄即可）

> 注意：實際前綴請用 `$wpdb->prefix`，以下使用 `wp_` 示意。

### 6.1 wp_donations

```sql
CREATE TABLE wp_donations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主鍵，自動遞增',
  donation_no VARCHAR(32) NOT NULL COMMENT '系統內部捐款編號（必須唯一）',
  site_id BIGINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '多站/多專案預留欄位，單站固定 1',
  form_id BIGINT UNSIGNED NOT NULL COMMENT 'Fluent Forms 的表單 ID',
  entry_id BIGINT UNSIGNED NULL COMMENT 'Fluent Forms 的送出紀錄 ID（若能取得則填）',
  donor_name VARCHAR(100) NOT NULL COMMENT '捐款人姓名（收據與後台顯示用）',
  donor_email VARCHAR(191) NOT NULL COMMENT '捐款人 Email（191 為索引安全長度）',
  tax_id VARCHAR(8) NULL COMMENT '統編（非必填，8碼）',
  amount INT UNSIGNED NOT NULL COMMENT '捐款金額（TWD 以元儲存）',
  currency CHAR(3) NOT NULL DEFAULT 'TWD' COMMENT '幣別代碼（預設 TWD）',
  donation_date DATETIME NOT NULL COMMENT '付款成功時間（報表主要依據）',
  status VARCHAR(20) NOT NULL COMMENT '捐款狀態（pending/paid/failed/refunded/cancelled）',
  purpose VARCHAR(191) NULL COMMENT '捐款用途/活動名稱/方案',
  note TEXT NULL COMMENT '內部備註（不輸出到收據）',
  user_id BIGINT UNSIGNED NULL COMMENT 'WP 使用者 ID（登入捐款可填）',
  ip VARBINARY(16) NULL COMMENT '捐款者 IP（IPv4/IPv6 binary）',
  user_agent VARCHAR(255) NULL COMMENT 'User-Agent（除錯/風控用）',
  created_at DATETIME NOT NULL COMMENT '建立時間（表單送出/建立捐款紀錄）',
  updated_at DATETIME NOT NULL COMMENT '更新時間（資料變動需刷新）',
  PRIMARY KEY (id),
  UNIQUE KEY uq_donation_no (donation_no),
  KEY idx_donation_date (donation_date),
  KEY idx_status_date (status, donation_date),
  KEY idx_donor_email (donor_email),
  KEY idx_tax_id (tax_id),
  KEY idx_form_date (form_id, donation_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='捐款主表';
```

### 6.2 wp_donation_payments

```sql
CREATE TABLE wp_donation_payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主鍵，自動遞增',
  donation_id BIGINT UNSIGNED NOT NULL COMMENT '對應捐款主表 ID（FK）',
  provider VARCHAR(20) NOT NULL DEFAULT 'newebpay' COMMENT '金流提供者（固定 newebpay）',
  merchant_order_no VARCHAR(50) NOT NULL COMMENT '商店訂單編號（送給藍新，對帳主鍵之一）',
  trade_no VARCHAR(50) NULL COMMENT '藍新交易序號（成功後通常有值）',
  payment_type VARCHAR(30) NULL COMMENT '付款方式（信用卡/ATM/超商等）',
  amount INT UNSIGNED NOT NULL COMMENT '本次交易金額（理論上等於 donations.amount）',
  currency CHAR(3) NOT NULL DEFAULT 'TWD' COMMENT '幣別代碼（預設 TWD）',
  status VARCHAR(20) NOT NULL COMMENT '交易狀態（created/redirected/paid/failed/expired/refunded）',
  paid_at DATETIME NULL COMMENT '付款成功時間（status=paid 時應填）',
  failure_reason TEXT NULL COMMENT '付款失敗原因（包含藍新金流回傳的原始錯誤碼）',
  raw_request LONGTEXT NULL COMMENT '原始回呼 payload（必須脫敏或加密後存放）',
  created_at DATETIME NOT NULL COMMENT '建立時間（建立交易/收到回呼）',
  PRIMARY KEY (id),
  UNIQUE KEY uq_provider_merchant (provider, merchant_order_no),
  KEY idx_donation_id (donation_id),
  KEY idx_trade_no (trade_no),
  KEY idx_status_paidat (status, paid_at),
  CONSTRAINT fk_payments_donation
    FOREIGN KEY (donation_id) REFERENCES wp_donations(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='金流交易/回呼事件表';
```

### 6.3 wp_donation_receipts

```sql
CREATE TABLE wp_donation_receipts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主鍵，自動遞增',
  donation_id BIGINT UNSIGNED NOT NULL COMMENT '對應捐款主表 ID（FK）',
  receipt_no VARCHAR(50) NOT NULL COMMENT '收據編號（必須唯一）',
  template_id BIGINT UNSIGNED NOT NULL COMMENT '使用的 PDF 模板 ID（FK）',
  pdf_url TEXT NULL COMMENT 'PDF 儲存位置（URL 或相對路徑）',
  pdf_hash CHAR(64) NULL COMMENT 'PDF 檔案 hash（驗證/避免重複）',
  status VARCHAR(20) NOT NULL COMMENT '收據狀態（pending/generated/sent/void）',
  generated_at DATETIME NULL COMMENT 'PDF 產生時間（generated/sent 時應填）',
  sent_at DATETIME NULL COMMENT '寄送時間（sent 時必填）',
  created_at DATETIME NOT NULL COMMENT '建立時間',
  PRIMARY KEY (id),
  UNIQUE KEY uq_receipt_no (receipt_no),
  KEY idx_donation_id (donation_id),
  KEY idx_status_created (status, created_at),
  CONSTRAINT fk_receipts_donation
    FOREIGN KEY (donation_id) REFERENCES wp_donations(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_receipts_template
    FOREIGN KEY (template_id) REFERENCES wp_donation_templates(id)
    ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='收據/PDF 表';
```

### 6.4 wp_donation_templates

```sql
CREATE TABLE wp_donation_templates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主鍵，自動遞增',
  name VARCHAR(191) NOT NULL COMMENT '模板名稱（後台顯示用）',
  file_id BIGINT UNSIGNED NOT NULL COMMENT 'WP attachment id（PDF 檔案）',
  mapping_json LONGTEXT NOT NULL COMMENT '欄位座標設定 JSON（頁碼/x/y/字體/大小等）',
  is_active TINYINT(1) NOT NULL DEFAULT 1 COMMENT '是否啟用（停用不可用於新收據）',
  created_at DATETIME NOT NULL COMMENT '建立時間',
  updated_at DATETIME NOT NULL COMMENT '更新時間',
  PRIMARY KEY (id),
  KEY idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='PDF 模板表';
```

### 6.5 wp_donation_export_logs

```sql
CREATE TABLE wp_donation_export_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主鍵，自動遞增',
  user_name VARCHAR(255) NOT NULL COMMENT '使用者名稱',
  exported_at DATETIME NOT NULL COMMENT '下載時間',
  PRIMARY KEY (id),
  KEY idx_exported_at (exported_at),
  KEY idx_user_name (user_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='CSV 匯出下載記錄表';
```

---

## 7. AI 實作提示（務必遵守）

1. 插入/更新 donations、payments、receipts 時，務必同步更新 `updated_at`（donations/templates）。
2. 任何狀態欄位寫入前都要檢查白名單。
3. `merchant_order_no` 必須能唯一定位到一筆捐款（透過 payments 的唯一索引）。
4. 付款成功回呼處理流程最少要做到：

   * upsert `wp_donation_payments`（依 provider+merchant_order_no）
   * 更新 `wp_donations` → status=paid、donation_date=paid_at
   * 建立或更新 `wp_donation_receipts` → status=pending（等待產 PDF）
5. 不要刪除 templates；要停用用 `is_active=0`。

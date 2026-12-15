# ai-discount-creation Specification

## Purpose

Lets staff create a discount by describing it to the admin AI assistant in a chat message. The chat shows exactly what will be created, the discount is created only after the staff member approves it there, every attempt is logged, and the admin discount list marks the discounts the assistant created. This spec defines the supported settings, defaults, validation, permissions, approval, storefront resync, audit trail and that mark.

## Requirements

### Requirement: Discount creation follows the settings switch for changes

The admin AI assistant SHALL offer a `create_discount` tool only while the single switch on the AI Assistant settings page that allows the assistant to make changes is on. The switch SHALL be off by default. The discount tool SHALL have no toggle of its own.

#### Scenario: Changes allowed

- **WHEN** an administrator has turned the switch on and a staff member with `ai:chat` and `sales:manage-discounts` asks the assistant to create a discount
- **THEN** the assistant can use the tool

#### Scenario: Changes not allowed

- **WHEN** the switch is off, as it is by default, and staff ask the assistant to create a discount
- **THEN** the assistant has no tool to create it, behaves as it did before this change, and no discount is created

#### Scenario: Settings page

- **WHEN** an administrator opens the AI Assistant settings page
- **THEN** it shows the single switch that allows the assistant to make changes, and the Create discount tool is not listed among the tools that can be enabled

### Requirement: Only staff who manage discounts can create them

The tool SHALL be offered only in the conversation of a staff member who can use the assistant and holds the `sales:manage-discounts` permission or is an administrator. If the tool is called for anyone else, it SHALL refuse and write nothing except the audit entry.

#### Scenario: Staff without the permission

- **WHEN** a staff member with `ai:chat` but without `sales:manage-discounts` asks the assistant to create a discount
- **THEN** the assistant has no tool to create it, and no discount is created

#### Scenario: Called for someone without the permission

- **WHEN** the tool is called in the conversation of a staff member who lost `sales:manage-discounts` after the summary was shown
- **THEN** the tool refuses, and no discount is created

### Requirement: The tool only creates new discounts

The tool SHALL only create new discounts. It SHALL NOT change or delete existing discounts or any other existing record.

#### Scenario: Request to change an existing discount

- **WHEN** staff ask the assistant to change the end date of an existing discount
- **THEN** the tool offers no way to change it, and the existing discount is unchanged

### Requirement: The staff member approves a summary of exactly what will be created

Before creating, the tool SHALL validate the request and resolve every referenced record. For a valid request, the chat SHALL show the staff member a summary of every setting the discount will get, including the defaults the tool filled in and every record each reference resolved to (with name and ID), with an Approve and a Reject button. The summary SHALL be built by the system from the validated request, not written by the assistant. Nothing SHALL be written before the staff member approves.

#### Scenario: Valid request

- **WHEN** staff ask for "15% off the Summer collection until 31 August, coupon SUMMER15"
- **THEN** the chat shows a summary with the name, handle, Advanced amount off type, 15%, coupon SUMMER15, the start and end, priority, stop, channels, customer groups and the Summer collection limitation with its ID, with Approve and Reject, and no discount exists yet

#### Scenario: Defaults are shown

- **WHEN** the shop has one channel and one customer group, and the request names no channel, customer group, start or priority
- **THEN** the summary shows that channel, that customer group, a start of "when created", no end, and priority 1, each marked as a default

### Requirement: Only an approved request creates the discount

The tool SHALL create a discount only after the staff member approves its summary, and SHALL create exactly what the summary showed.
- Rejecting the summary SHALL create nothing, and the assistant SHALL be told it was rejected.
- Sending a new chat message instead of approving or rejecting SHALL create nothing from that summary.

#### Scenario: Approved

- **WHEN** staff click Approve on a summary
- **THEN** the discount is created exactly as summarized

#### Scenario: Rejected

- **WHEN** staff click Reject on a summary
- **THEN** no discount is created, and the assistant is told the request was rejected

#### Scenario: Changed request

- **WHEN** staff answer a summary with the message "make it 20% instead" instead of approving it
- **THEN** nothing is created from the first summary, and a new summary with 20% needs approval before the discount is created

### Requirement: An approval does not cover changed data

If, when the summary is approved, the request no longer passes validation or would create something other than the summary showed, the tool SHALL write nothing and SHALL report why, so that a new summary can be approved.

#### Scenario: Data changed before approval

- **WHEN** another discount takes the coupon `SUMMER15` after the summary was shown and staff then approve it
- **THEN** no discount is created, and the tool reports that the coupon is already used

#### Scenario: Reference resolves differently

- **WHEN** the collection shown in the summary is renamed and another collection takes its name before staff approve
- **THEN** no discount is created, and the tool returns the new summary for approval

### Requirement: One approved request creates at most one discount

An approved request SHALL create at most one discount, even if its execution is retried.

#### Scenario: Execution retried

- **WHEN** the approved request is executed a second time, for example by a retried job
- **THEN** no second discount is created, and the result names the discount created the first time

### Requirement: Missing essentials are asked for

When a request lacks a setting that has no default, the tool SHALL refuse it without asking for approval, with a message naming what is missing, so the assistant asks the staff member. The settings that have no default are:
- the discount type;
- the name;
- for Advanced amount off: a percentage, a fixed amount or free shipping;
- for Buy X Get Y: at least one condition item and at least one reward item.

#### Scenario: No value

- **WHEN** staff ask for "a discount on the Summer collection" without a percentage, amount or free shipping
- **THEN** the tool names the missing value, no summary is shown for approval, and nothing is created

#### Scenario: Buy X Get Y without a reward

- **WHEN** staff ask for a Buy X Get Y discount that names condition products but no reward
- **THEN** the tool names the missing reward items, and no summary is shown for approval

### Requirement: Channels and customer groups are asked for only when there is a choice

When a request names no channel and the shop has only one channel, the tool SHALL use that channel without asking. When the shop has more than one, the tool SHALL refuse the request without asking for approval and list every channel with its ID, so the assistant asks which ones to use. Customer groups SHALL work the same way. The discount SHALL be enabled in the chosen channels, enabled and visible for the chosen customer groups, and disabled in every other channel and customer group.

#### Scenario: Several customer groups

- **WHEN** the shop has the customer groups Retail and Wholesale and staff ask for a discount without naming a customer group
- **THEN** the tool lists Retail and Wholesale with their IDs as the choices, no summary is shown for approval, and nothing is created

#### Scenario: Several channels

- **WHEN** the shop has two channels and staff ask for a discount without naming a channel
- **THEN** the tool lists both channels with their IDs as the choices, and no summary is shown for approval

### Requirement: Defaults for settings the request does not give

When a request does not give these settings, the tool SHALL use these defaults:
- the discount starts when it is created and has no end;
- priority is 1, stop is off, and there is no coupon, usage limit or minimum cart amount;
- for Buy X Get Y, the minimum quantity is 1 and rewards are not added automatically.

The handle SHALL be a slug of the name, with a numeric suffix when that slug is already taken.

#### Scenario: Minimal request

- **WHEN** a shop has one channel and one customer group, and staff approve the summary for "10% off everything" named "Winter sale"
- **THEN** the discount starts at creation with no end, is enabled in that channel and for that customer group, has priority 1, stop off, no coupon or limits, and handle `winter-sale`

#### Scenario: Handle already taken

- **WHEN** a discount with handle `winter-sale` exists and staff create another "Winter sale" without giving a handle
- **THEN** the new discount gets the handle `winter-sale-2`

### Requirement: Common discount settings

The tool SHALL accept these settings for both discount types:
- name and handle;
- start and end;
- priority from 1 to 100;
- stop;
- coupon;
- max uses and max uses per user, as positive whole numbers;
- a minimum cart amount;
- the channels and customer groups it applies to;
- the customers it is restricted to.

A date without a time SHALL start at the beginning of the day, or end at the end of the day, in the application timezone.

#### Scenario: Date-only end

- **WHEN** staff ask for a discount that ends on 31 August 2027
- **THEN** the discount ends at 23:59:59 on 31 August 2027

#### Scenario: Restricted to one customer group and customer

- **WHEN** staff ask for a discount for the Wholesale customer group and the customer Acme Ltd only
- **THEN** the discount is enabled only for the Wholesale customer group and is restricted to Acme Ltd

### Requirement: Common settings are validated like the admin form

The tool SHALL refuse, without asking for approval:
- a handle that is given and already taken;
- a coupon already used by another discount (case-insensitive);
- an end that is not after the start;
- a priority outside 1–100;
- a usage limit that is not a positive whole number.

A coupon SHALL be stored in upper case.

#### Scenario: Coupon already used

- **WHEN** a discount with coupon `SUMMER15` exists and staff ask for a new discount with coupon `summer15`
- **THEN** the tool refuses it, saying the coupon is already used

#### Scenario: End before start

- **WHEN** staff ask for a discount that starts on 10 September and ends on 1 September
- **THEN** the tool refuses it, saying the end must be after the start

### Requirement: Advanced amount off settings

For an Advanced amount off discount, the tool SHALL accept:
- a percentage greater than 0 and at most 100, or a fixed amount per currency, but not both;
- free shipping.

Fixed amounts and minimum cart amounts SHALL be given in major units and stored in each currency's minor units. They SHALL default to the default currency when no currency is named. An unknown or disabled currency SHALL be refused.

#### Scenario: Fixed amount in the default currency

- **WHEN** staff approve the summary for "10 RON off" and RON is the default currency with factor 100
- **THEN** the discount is stored with `data.fixed_value` true and `data.fixed_values.RON` 1000

#### Scenario: Free shipping only

- **WHEN** staff approve the summary for a free-shipping coupon `SHIPFREE` with no percentage or amount
- **THEN** the discount is stored with `data.free_shipping` true and no percentage

#### Scenario: Percentage and fixed amount together

- **WHEN** staff ask for "10% and 5 RON off"
- **THEN** the tool refuses it, saying a discount takes either a percentage or a fixed amount

### Requirement: A fixed-amount coupon needs a covering minimum cart amount

The tool SHALL refuse an Advanced amount off discount that has a coupon and a fixed amount unless every currency with a fixed amount also has a minimum cart amount that is at least that fixed amount. This is the rule the admin edit form enforces.

#### Scenario: Missing minimum

- **WHEN** staff ask for coupon `TEN` taking 10 RON off with no minimum cart amount
- **THEN** the tool refuses it, saying a fixed-amount coupon needs a minimum cart amount

#### Scenario: Minimum below the amount

- **WHEN** staff ask for coupon `TEN` taking 10 RON off with a minimum cart amount of 5 RON
- **THEN** the tool refuses it, saying the minimum cart amount must not be below the fixed amount

### Requirement: Advanced amount off limitations and exclusions

For an Advanced amount off discount, the tool SHALL accept products, variants, collections and brands as limitations (only these are discounted) and as exclusions (these are never discounted). They SHALL be stored as the admin limitations pages store them.

#### Scenario: Collection limitation with a product exclusion

- **WHEN** staff approve the summary for "20% off the Shoes collection except product Classic Loafer"
- **THEN** the discount has the Shoes collection as a limitation and Classic Loafer as an exclusion, and at checkout it discounts Shoes products other than Classic Loafer

### Requirement: Buy X Get Y settings

For a Buy X Get Y discount, the tool SHALL accept:
- a minimum quantity of at least 1;
- whether rewards are added to the cart automatically;
- condition products, variants and collections;
- reward products, variants and collections.

Reward quantity and maximum reward quantity SHALL be 1, as the admin form fixes them. Free shipping, percentages, fixed amounts, limitations and exclusions SHALL be refused for this type.

#### Scenario: Gift with purchase

- **WHEN** staff approve the summary for "buy 2 from the Coffee collection, get product Mug free, add it automatically"
- **THEN** the discount is Buy X Get Y with minimum quantity 2, reward quantity 1, maximum reward quantity 1, automatic rewards on, the Coffee collection as a condition and Mug as a reward

#### Scenario: Free shipping requested for Buy X Get Y

- **WHEN** staff ask for a Buy X Get Y discount with free shipping
- **THEN** the tool refuses it, saying free shipping is only available for Advanced amount off

### Requirement: References resolve to exactly one record

The tool SHALL resolve each referenced record to exactly one record, and SHALL accept `id:<n>` for any record type. Otherwise it SHALL match by:
- products: variant SKU or name;
- variants: SKU;
- collections and brands: name;
- channels and customer groups: handle or name;
- customers: name, company name or user email.

A reference that is a bare number SHALL also match the record with that ID, in addition to the matches above.

A reference that matches no record or several records SHALL be refused without asking for approval, listing up to 5 candidates with their IDs.

#### Scenario: Product by bare ID

- **WHEN** the assistant refers to product `24`, product 24 exists, and no other product's SKU or searched text contains 24
- **THEN** the summary shows product 24

#### Scenario: Bare ID that another product's text contains

- **WHEN** the assistant refers to product `24`, product 24 exists, and another product's searched text contains 24
- **THEN** the tool refuses it and lists both products with their IDs, so the assistant can ask which one is meant

#### Scenario: Product by SKU

- **WHEN** staff limit a discount to SKU `LOAF-42` and one variant has that SKU
- **THEN** the summary shows that variant's product, with its name and ID, as the limitation

#### Scenario: Ambiguous collection

- **WHEN** staff limit a discount to the "Sale" collection and two collections are named Sale
- **THEN** the tool refuses it and lists both collections with their IDs, so the assistant can ask which one is meant

#### Scenario: Unknown brand

- **WHEN** staff exclude the brand "Nonexistent" and no brand matches
- **THEN** the tool refuses it, saying no brand matches "Nonexistent"

### Requirement: Creation is all-or-nothing

The tool SHALL write the discount and all of its related settings atomically. If any part fails, nothing SHALL be written, and the tool SHALL return a message saying the discount was not created.

#### Scenario: Failure while saving

- **WHEN** saving a limitation fails after the discount row was written
- **THEN** no discount, channel, customer group or limitation row remains, and the assistant reports that the discount was not created

### Requirement: Created discounts behave like admin-created ones

A discount created by the tool SHALL apply in carts and orders exactly as an equivalent discount created in the admin. After creation, the tool SHALL trigger the same storefront and search resync that the admin triggers when a discount's channel availability changes. The tool's result SHALL include the new discount's ID, name and admin URL.

#### Scenario: Automatic discount reaches the storefront

- **WHEN** staff create an automatic 10% discount limited to the Shoes collection
- **THEN** a cart with a Shoes product gets 10% off that line, and the affected products are queued for resync in the search index and product feeds

#### Scenario: Result links the discount

- **WHEN** a discount is created
- **THEN** the tool result contains the discount ID, name and its admin edit URL

### Requirement: Every attempt is logged

The system SHALL write an `ai-assistant` activity log entry every time the tool is called, refused calls included. The entry's causer SHALL be the staff member. It SHALL record:
- their latest chat message;
- the conversation ID and the tool call ID;
- the tool arguments;
- the outcome and the message returned to the assistant, or the summary shown for approval.

A created discount SHALL be the entry's subject. The staff member's Approve or Reject decision is kept with the conversation.

#### Scenario: Outcomes

- **WHEN** calls are shown for approval, are approved and create the discount, are refused as invalid, lack permission, or fail while saving
- **THEN** their entries record the outcome `requested`, `created`, `invalid`, `denied` or `failed` respectively

#### Scenario: Successful creation

- **WHEN** a discount is created after approval
- **THEN** an `ai-assistant` activity entry exists with the staff member as causer, the discount as subject, outcome created, and the chat message, tool call ID and arguments in its properties

#### Scenario: Denied attempt

- **WHEN** the tool is called for a staff member without permission
- **THEN** an `ai-assistant` activity entry exists with outcome denied, and no discount exists

### Requirement: Changes are attributed to the staff member

Activity entries that the discount and its related models record while the tool creates them SHALL name the chatting staff member as the causer, as they would for a discount created in the admin.

#### Scenario: Discount created activity

- **WHEN** the tool creates a discount
- **THEN** the discount's own `created` activity entry has the chatting staff member as its causer

### Requirement: The discount list marks discounts the assistant created

Every discount the tool creates SHALL be marked as created by the assistant. The admin discount list SHALL show an "AI" badge for marked discounts in a column of its own, and staff SHALL be able to sort the list by that column, as they can by name, start and end. Discounts created in any other way SHALL show no badge.

#### Scenario: Badge in the list

- **WHEN** one discount was created by the assistant and another in the admin
- **THEN** the discount list shows the AI badge for the first and no badge for the second

#### Scenario: Sorting by the badge

- **WHEN** staff sort the discount list by the AI column in descending order
- **THEN** the discounts the assistant created come first

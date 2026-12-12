=== Storekeep – Task Board for WooCommerce ===
Contributors: taskbuilder
Tags: woocommerce, tasks, to-do, kanban, store management
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A task board for your WooCommerce store. New orders, low stock, refunds and reviews become tasks for your shop staff automatically.

== Description ==

Storekeep gives your store team one board for everything that needs doing. Tasks are created for you when something happens in your shop, assigned to the right person, and closed when the work is finished.

= Tasks created automatically =

* **New orders** – "Fulfil order #1234 for Jane Smith", with the items, shipping method and customer note. Choose which order statuses create a task.
* **Low stock** – "Restock Blue T-shirt (3 left)" when a product reaches its low-stock level.
* **Out of stock** – an urgent task when a product sells out.
* **Refunds** – check every refund, with the amount and reason.
* **Reviews** – reply to new product reviews, or only to low-rated ones.

For each event, choose who gets the task, its priority, and how many days until it is due.

= Tasks close themselves =

* An order's task is marked done when the order is completed.
* A stock task is marked done when the product is restocked.

= A board for the whole team =

* Kanban board with To do, In progress and Done. Drag a card to change its status.
* Filter by person, type and priority, or search.
* Add your own tasks for anything else in the store.
* Each card links to its order, product or review.
* Overdue tasks are highlighted.

= Built into WooCommerce =

* A Storekeep box on every order screen: see, tick off and add tasks for that order.
* A Storekeep dashboard widget with your open, overdue and unassigned tasks.
* A count of your open tasks next to WooCommerce → Storekeep.
* An email when a task is assigned to someone.
* Works with WooCommerce's order tables (HPOS).

Shop managers and administrators can use Storekeep. Developers can change this with the `storekeep_capability` filter.

= 🧩 More Plugins From the Taskbuilder Team =

* [ClientApprove](https://wordpress.org/plugins/clientapprove/) – Send a page or post to a client for review, collect their feedback, and get one-click approval. Reviewers don't need a WordPress account, and approvals are flagged when the content changes afterwards.
* [Taskbuilder – Project Management & Task Management Tool With Kanban Board](https://wordpress.org/plugins/taskbuilder/) – Manage projects, tasks, and team collaboration directly from your WordPress dashboard. Organize work with Kanban boards, assign tasks to team members, track progress, and manage projects efficiently.
== Installation ==

1. Install and activate WooCommerce.
2. Upload the `storekeep` folder to `/wp-content/plugins/`, or install the zip from Plugins → Add New.
3. Activate Storekeep.
4. Go to WooCommerce → Storekeep → Automations to choose which events create tasks and who gets them.

== Frequently Asked Questions ==

= Will I get a duplicate task if an order changes status twice? =

No. Storekeep creates only one open task per order, product or review for each event.

= Who can be assigned a task? =

Any user who can manage WooCommerce, such as shop managers and administrators.

= Does it work without Taskbuilder? =

Yes. Storekeep is a standalone plugin. If you need full project management, try Taskbuilder and its WooCommerce add-on.

= What happens to my tasks if I delete the plugin? =

Deleting the plugin removes its tasks and settings. Deactivating it keeps them.

== Screenshots ==

1. The task board. New orders, low stock, refunds and reviews arrive as tasks automatically.
2. Adding or editing a task: assignee, priority, due date and notes.
3. Automations: choose which store events create tasks, who gets them, and how urgent they are.
4. The Storekeep box on the order screen shows and adds tasks for that order.
5. The dashboard widget shows each person the tasks assigned to them.

== Changelog ==

= 1.0.0 =
* First release.

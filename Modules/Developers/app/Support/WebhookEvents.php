<?php

namespace Modules\Developers\Support;

use Modules\Business\Models\Business;

/**
 * The webhook event catalog, grouped by the Feature Manager feature that
 * produces each event. A group only shows (and its events only fire) while
 * the business has that feature turned on.
 *
 * Event keys match the AutomationRunnerService trigger keys, so every
 * dispatch() call also feeds webhooks. Keys already stored on webhooks
 * (sale.created, order.created ...) must never be renamed.
 */
class WebhookEvents
{
    public static function groups(): array
    {
        return [
            [
                'feature' => 'point_of_sale',
                'label'   => 'Point of Sale',
                'icon'    => 'fa-cash-register',
                'events'  => [
                    'sale.created'        => ['Sale created', 'A sale is completed at the till'],
                    'sale.voided'         => ['Sale voided', 'A sale is cancelled'],
                    'sale.refunded'       => ['Sale refunded', 'Items are returned and refunded'],
                    'customer.created'    => ['Customer created', 'A new customer is added'],
                    'eod.settled'         => ['Day closed', 'End of day is settled'],
                    'eod.withdraw'        => ['Cash withdrawn', 'Cash is taken out of the drawer'],
                    'installment.sold'    => ['Installment plan sold', 'A product is sold on installments'],
                    'installment.paid'    => ['Installment paid', 'A customer pays an installment'],
                    'gift_card.issued'    => ['Gift card issued', 'New gift cards are created'],
                    'gift_card.redeemed'  => ['Gift card redeemed', 'A gift card is used on a sale'],
                ],
            ],
            [
                'feature' => 'sales_management',
                'label'   => 'Sales Management',
                'icon'    => 'fa-file-invoice-dollar',
                'events'  => [
                    'invoice.created'        => ['Invoice created', 'A new invoice is made'],
                    'invoice.paid'           => ['Invoice paid', 'An invoice is fully paid'],
                    'quotation.created'      => ['Quotation created', 'A new quotation is made'],
                    'quotation.sent'         => ['Quotation sent', 'A quotation is marked as sent'],
                    'quotation.accepted'     => ['Quotation accepted', 'The customer accepts a quotation'],
                    'quotation.rejected'     => ['Quotation rejected', 'The customer rejects a quotation'],
                    'sales_order.created'    => ['Sales order created', 'A new sales order is made'],
                    'sales_order.confirmed'  => ['Sales order confirmed', 'A sales order is confirmed'],
                    'sales_order.completed'  => ['Sales order completed', 'A sales order is completed'],
                    'sales_order.cancelled'  => ['Sales order cancelled', 'A sales order is cancelled'],
                ],
            ],
            [
                'feature' => 'product_management',
                'label'   => 'Product Management',
                'icon'    => 'fa-box',
                'events'  => [
                    'product.created' => ['Product created', 'A new product is added'],
                    'product.updated' => ['Product updated', 'A product is changed'],
                    'product.deleted' => ['Product deleted', 'A product is removed'],
                ],
            ],
            [
                'feature' => 'stock_management',
                'label'   => 'Stock Management',
                'icon'    => 'fa-warehouse',
                'events'  => [
                    'stock.updated'          => ['Stock updated', 'Stock goes up from a GRN'],
                    'stock.low'              => ['Stock low', 'A product drops to 5 or fewer in stock'],
                    'stock.out'              => ['Out of stock', 'A product reaches 0 in stock'],
                    'grn.created'            => ['GRN created', 'Goods are received from a supplier'],
                    'order.created'          => ['Purchase order created', 'A new purchase order is made'],
                    'supplier.created'       => ['Supplier created', 'A new supplier is added'],
                    'cheque.created'         => ['Supplier cheque written', 'A cheque is written to a supplier'],
                    'cheque.expired'         => ['Supplier cheque overdue', 'A supplier cheque passes its date'],
                    'stock.audit.finalized'  => ['Stock audit finished', 'A stock count is finalized'],
                    'stock_transfer.created' => ['Stock transfer sent', 'Stock is sent to another branch'],
                    'stock_transfer.received'=> ['Stock transfer received', 'A branch receives a transfer'],
                ],
            ],
            [
                'feature' => 'restaurant',
                'label'   => 'Restaurant',
                'icon'    => 'fa-utensils',
                'events'  => [
                    'restaurant.order.created'       => ['Order placed', 'A new table, takeaway or delivery order'],
                    'restaurant.order.status'        => ['Order status changed', 'An order is preparing, ready or served'],
                    'restaurant.order.paid'          => ['Order paid', 'An order is paid and closed'],
                    'restaurant.order.cancelled'     => ['Order cancelled', 'An order is cancelled'],
                    'restaurant.reservation.created' => ['Reservation made', 'A table is booked'],
                    'restaurant.reservation.status'  => ['Reservation status changed', 'A booking is seated, cancelled or no-show'],
                    'restaurant.item.sold_out'       => ['Item sold out', 'A menu item is marked sold out'],
                    'restaurant.waste.recorded'      => ['Waste recorded', 'Food or ingredient waste is logged'],
                ],
            ],
            [
                'feature' => 'service_management',
                'label'   => 'Services',
                'icon'    => 'fa-screwdriver-wrench',
                'events'  => [
                    'service_request.created' => ['Service request created', 'A new service request comes in'],
                    'job_order.created'       => ['Job order created', 'A repair job is opened'],
                    'job_order.status'        => ['Job status changed', 'A job moves to a new status'],
                    'job_order.completed'     => ['Job handed over', 'A finished job is handed over and paid'],
                ],
            ],
            [
                'feature' => 'ecommerce',
                'label'   => 'E-Commerce',
                'icon'    => 'fa-cart-shopping',
                'events'  => [
                    'ecom.order.placed'     => ['Web order placed', 'A customer orders on your website'],
                    'ecom.order.updated'    => ['Web order status changed', 'A web order moves to a new status'],
                    'ecom.message.received' => ['Contact message received', 'Someone sends the website contact form'],
                ],
            ],
            [
                'feature' => 'crm',
                'label'   => 'CRM',
                'icon'    => 'fa-handshake',
                'events'  => [
                    'crm.lead.created'       => ['Lead created', 'A new lead is added'],
                    'crm.lead.stage_changed' => ['Lead stage changed', 'A lead moves to another stage'],
                    'crm.quotation.sent'     => ['Quotation sent to lead', 'A CRM quotation is sent'],
                    'crm.followup.overdue'   => ['Follow-up overdue', 'A follow-up date has passed'],
                    'crm.task.created'       => ['Task created', 'A new CRM task is added'],
                    'crm.task.completed'     => ['Task completed', 'A CRM task is done'],
                ],
            ],
            [
                'feature' => 'bill_management',
                'label'   => 'Bill Management',
                'icon'    => 'fa-receipt',
                'events'  => [
                    'bill.created'          => ['Bill created', 'A new bill is added'],
                    'bill.paid'             => ['Bill paid', 'A bill payment is recorded'],
                    'loan.created'          => ['Loan created', 'A new loan is added'],
                    'loan.installment.paid' => ['Loan installment paid', 'A loan installment is paid'],
                    'rental.created'        => ['Rental created', 'A new rental is added'],
                    'rental.paid'           => ['Rent paid', 'A rent payment is recorded'],
                    'property.created'      => ['Property created', 'A new property is added'],
                ],
            ],
            [
                'feature' => 'human_resources',
                'label'   => 'Human Resources',
                'icon'    => 'fa-user-tie',
                'events'  => [
                    'hr.employee.created' => ['Employee added', 'A new employee is added'],
                    'hr.leave.requested'  => ['Leave requested', 'An employee asks for leave'],
                    'hr.leave.approved'   => ['Leave approved', 'A leave request is approved'],
                    'hr.leave.rejected'   => ['Leave rejected', 'A leave request is rejected'],
                    'hr.payroll.paid'     => ['Payroll paid', 'Salaries for a cycle are paid'],
                ],
            ],
            [
                'feature' => 'project_management',
                'label'   => 'Projects',
                'icon'    => 'fa-diagram-project',
                'events'  => [
                    'project.created'      => ['Project created', 'A new project is added'],
                    'project.task.created' => ['Task created', 'A new project task is added'],
                    'project.task.completed' => ['Task completed', 'A project task is done'],
                    'project.milestone.completed' => ['Milestone completed', 'A milestone is reached'],
                ],
            ],
            [
                'feature' => 'event_management',
                'label'   => 'Event Management',
                'icon'    => 'fa-calendar-check',
                'events'  => [
                    'event.created'            => ['Event created', 'A new event is added'],
                    'event.attendee.registered'=> ['Attendee registered', 'Someone registers for an event'],
                    'event.attendee.checked_in'=> ['Attendee checked in', 'An attendee arrives at the event'],
                ],
            ],
        ];
    }

    /** Flat key => label map of every event, enabled or not. */
    public static function all(): array
    {
        $out = [];
        foreach (self::groups() as $g) {
            foreach ($g['events'] as $key => [$label]) {
                $out[$key] = $label;
            }
        }

        return $out;
    }

    /** Event key => feature key. */
    public static function featureOf(string $event): ?string
    {
        foreach (self::groups() as $g) {
            if (isset($g['events'][$event])) {
                return $g['feature'];
            }
        }

        return null;
    }

    /** The groups this business can use, in the shape the clients render. */
    public static function groupsFor(Business $business): array
    {
        $out = [];
        foreach (self::groups() as $g) {
            if (! $business->hasFeature($g['feature'])) {
                continue;
            }
            $events = [];
            foreach ($g['events'] as $key => [$label, $desc]) {
                $events[] = ['key' => $key, 'label' => $label, 'description' => $desc];
            }
            $out[] = [
                'feature' => $g['feature'],
                'label'   => $g['label'],
                'icon'    => $g['icon'],
                'events'  => $events,
            ];
        }

        return $out;
    }

    /** Flat key => label map of the events this business can use. */
    public static function enabledFor(Business $business): array
    {
        $out = [];
        foreach (self::groupsFor($business) as $g) {
            foreach ($g['events'] as $e) {
                $out[$e['key']] = $e['label'];
            }
        }

        return $out;
    }

    public static function isEnabledFor(string $event, Business $business): bool
    {
        $feature = self::featureOf($event);

        return $feature !== null && $business->hasFeature($feature);
    }
}

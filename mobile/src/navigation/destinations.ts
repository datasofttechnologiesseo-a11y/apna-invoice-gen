import type { Href } from 'expo-router';

import type { Can } from '@/api/types';
import type { IconName } from '@/components/icon';

/**
 * Every screen the search can open, with the words people use for it (bill,
 * udhaar, kharcha, maal), not only our labels. A new screen needs a line here.
 */
export type Destination = { label: string; hint: string; icon: IconName; href: Href; keywords: string; area?: keyof Can; quick?: boolean };

const d = (label: string, hint: string, icon: IconName, href: string, keywords: string, more: { area?: keyof Can; quick?: boolean } = {}): Destination => ({ label, hint, icon, href: href as Href, keywords, ...more });

export const DESTINATIONS: Destination[] = [
  d('New invoice', 'Make a GST bill', 'document-text', '/invoices/new', 'new bill sale tax invoice create make add banao banaye naya बिल बनाएं', { quick: true }),
  d('Speak the bill', 'Say it, and the bill is filled in', 'mic', '/invoices/speak', 'voice mic bolkar boliye awaaz speech bill invoice', { quick: true }),
  d('New quotation', 'Estimate or price for a customer', 'chatbox-ellipses', '/quotations/new', 'new quote estimate proforma challan'),
  d('New customer', 'Add a party', 'person-add', '/parties/new', 'new add customer party client buyer grahak ग्राहक', { quick: true }),
  d('New item', 'Goods or service', 'cube', '/items/new', 'new add product service item hsn sac maal barcode'),
  d('New purchase bill', 'From a vendor', 'cart', '/purchases/new', 'new purchase invoice supplier vendor itc kharid', { area: 'purchases' }),
  d('New expense', 'Rent, salary, fuel', 'wallet', '/expenses/new', 'new expense kharcha cost rent salary खर्चा', { area: 'expenses' }),
  d('New cash memo', 'Small buys', 'receipt', '/cash-memos/new', 'new cash purchase voucher', { area: 'cash_memos' }),
  d('New vendor', 'Add a supplier', 'storefront', '/vendors/new', 'new add vendor supplier party', { area: 'vendors' }),
  d('Take an advance', 'Money before the bill', 'cash', '/advances/new', 'advance receipt voucher token booking', { area: 'advances' }),

  d('Invoices', 'All your bills', 'document-text-outline', '/invoices', 'bills sales list invoice bikri print share whatsapp cancel edit e-way eway ewaybill बिल'),
  d('Unpaid invoices', 'Who has not paid yet', 'alert-circle-outline', '/invoices?status=outstanding', 'unpaid due overdue pending payment collect record udhaar baki', { quick: true }),
  d('Quotations', 'Estimates, proforma and challans', 'chatbox-ellipses-outline', '/quotations', 'quotes estimates proforma delivery challan'),
  d('Customers', 'Parties and their ledgers', 'people-outline', '/parties', 'customers party parties clients buyers khata ledger balance grahak ग्राहक'),
  d('Items and stock', 'Products, services, quantity left', 'cube-outline', '/items', 'items products services maal hsn sac stock inventory godown low stock barcode quantity स्टॉक', { quick: true }),
  d('Recurring invoices', 'Repeat a bill every month', 'repeat', '/recurring', 'recurring repeat monthly rent retainer subscription amc auto', { area: 'recurring' }),
  d('Advances received', 'Money taken before the bill', 'cash-outline', '/advances', 'advance receipt voucher token booking', { area: 'advances' }),
  d('Purchases', 'Bills from vendors', 'cart-outline', '/purchases', 'purchase bills supplier itc input tax credit', { area: 'purchases' }),
  d('Vendors', 'Suppliers and what you owe', 'storefront-outline', '/vendors', 'vendors suppliers payable', { area: 'vendors' }),
  d('Expenses', 'Rent, salary, fuel', 'wallet-outline', '/expenses', 'expenses kharcha costs spending खर्चा', { area: 'expenses' }),
  d('Cash memos', 'Small purchases', 'receipt-outline', '/cash-memos', 'cash memo purchase voucher', { area: 'cash_memos' }),

  d('GST returns', 'What to file and when', 'document-attach-outline', '/gst', 'gst return filing due date portal', { area: 'gst', quick: true }),
  d('GSTR-1', 'Sales return', 'document-attach-outline', '/gst/gstr1', 'outward sales return json portal', { area: 'gst' }),
  d('GSTR-2B match', 'Input tax credit to claim', 'document-attach-outline', '/gst/gstr2b', 'itc purchase match reconcile 2b', { area: 'gst' }),
  d('GSTR-3B', 'Tax to pay', 'document-attach-outline', '/gst/gstr3b', 'tax payable challan 3b', { area: 'gst' }),
  d('HSN summary', 'Sales by HSN and SAC', 'list-outline', '/gst/hsn', 'hsn sac summary code table 12', { area: 'gst' }),
  d('E-invoices', 'File for the portal, IRN and QR', 'qr-code-outline', '/gst/e-invoices', 'e-invoice einvoice irn irp qr json', { area: 'einvoices' }),
  d('Bank matching', 'Match the statement with your books', 'swap-horizontal', '/bank', 'bank reconciliation statement match upload', { area: 'bank' }),
  d('Reports', 'All registers, in Excel or PDF', 'bar-chart-outline', '/reports', 'reports registers sales purchase day book excel csv pdf export ca accountant', { area: 'reports' }),
  d('Profit & loss', 'Income, expenses and profit', 'trending-up', '/reports/pnl', 'profit loss p&l pnl hisaab income munafa', { area: 'reports' }),
  d('Receivables ageing', 'Pending payments, by age', 'hourglass-outline', '/reports/aging', 'receivables outstanding dues udhaar udhar unpaid pending baki aging ageing उधार', { area: 'reports' }),

  d('Company details', 'Name, GSTIN, address', 'business-outline', '/settings', 'company business gstin pan address firm switch add settings', { area: 'company_settings' }),
  d('Bank account and UPI QR', 'Printed on every bill', 'card-outline', '/settings/bank', 'bank account ifsc upi id qr code scan gpay phonepe paytm payment', { area: 'company_settings' }),
  d('Logo and signature', 'On every PDF', 'image-outline', '/settings/logo', 'logo signature stamp image photo letterhead', { area: 'company_settings' }),
  d('Invoice number and terms', 'Prefix, terms, LUT and design', 'options-outline', '/settings/invoice', 'invoice settings number numbering prefix series terms lut template design colour color due days', { area: 'company_settings' }),
  d('Team', 'Staff, accountant and roles', 'people', '/settings/team', 'team staff accountant ca users invite access role', { area: 'team' }),
  d('Notifications', 'Alerts and reminders', 'notifications-outline', '/notifications', 'alerts reminders bell notification'),
  d('Subscription', 'Status, usage and what it covers', 'ribbon-outline', '/subscription', 'subscription subscribe plan renew billing invoices left limit', { area: 'team' }),
  d('Refer a friend', 'Your code and friends', 'gift-outline', '/refer', 'refer referral code month reward invite', { area: 'team' }),
  d('Waiting to be sent', 'Entries made without internet', 'cloud-upload-outline', '/waiting', 'offline outbox waiting internet send later pending sync'),
  d('Profile and account', 'Your details, or delete the account', 'person-circle-outline', '/account', 'profile name mobile email account delete'),
  d('Help and app updates', 'Tutorial, support, version and log out', 'help-buoy-outline', '/more', 'tutorial video youtube hindi how to use learn sikhe logout log out sign help support contact whatsapp call customer care update version privacy terms'),
];

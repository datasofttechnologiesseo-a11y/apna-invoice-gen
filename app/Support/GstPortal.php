<?php

namespace App\Support;

/**
 * Pages of the government's free GST portals a return is filed on. Kept in
 * one place so every screen sends people to the same address.
 */
final class GstPortal
{
    public const LOGIN = 'https://services.gst.gov.in/services/login';

    public const RETURNS_DASHBOARD = 'https://return.gst.gov.in/returns/auth/dashboard';

    public const OFFLINE_TOOLS = 'https://www.gst.gov.in/download/returns';

    public const SEARCH_GSTIN = 'https://services.gst.gov.in/services/searchtp';

    public const EINVOICE = 'https://einvoice1.gst.gov.in';

    public const EWAY_BILL = 'https://ewaybillgst.gov.in';
}

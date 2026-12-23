<?php
namespace SDKRuntime\Models;

enum Formats: string
{
    case EMAIL = 'email';
    case DATE_TIME = 'date-time';
    case DATE = 'date';
}

<?php

enum EnrollemntStatusTAG: int
{
    case STATUS_ACTIVE = 1;
    case STATUS_TRANSFERRED = 2;
    case STATUS_CANCELED = 3;
    case STATUS_ABANDONED = 4;
    case STATUS_RESTORED = 5;
    case STATUS_APPROVED = 6;
    case STATUS_APPROVEDBYCOUNCIL = 7;
    case STATUS_DISAPPROVED = 8;
    case STATUS_CONCLUDED = 9;
    case STATUS_INDETERMINED = 10;
    case STATUS_DEATH = 11;
    case STATUS_ADVANCED = 12;
    case STATUS_REINTEGRATED = 13;
}

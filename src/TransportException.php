<?php
declare(strict_types=1);

namespace FootballSoccerApi;

/** No answer from the API itself: the connection failed, or something in between replied. */
final class TransportException extends ApiException
{
}

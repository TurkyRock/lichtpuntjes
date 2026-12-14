<?php
namespace App\Services;
class LocalAiPending extends AiWaitException {
 public function __construct(public readonly ?int $jobId=null){parent::__construct(\Carbon\CarbonImmutable::now('UTC')->addSeconds(60),'local_queue');}
}

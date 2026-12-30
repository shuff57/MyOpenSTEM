<?php
// A short worksheet has two independent jobs after transcription:
// compare the student cards to the page and draft keys from the student
// cards alone. Nothing from this object goes into a checkpoint or another
// import. Only the normal writer pipeline can apply a reply, after audit.
final class StemStudioPageWriters {
    private array $replies=[];
    private array $transcribed=[];
    private array $solutions=[];
    private array $scheduled=[];
    private int $auditing=0;
    private ?array $spaceReceipt=null;

    public function __construct(private array $scans=[]) {}

    // Like a normal box reader, this cannot apply its own reply. The
    // final check rederives every field, key, index and original page hash.
    public function takeSpaces(): ?array {
        $receipt=$this->spaceReceipt;
        $this->spaceReceipt=null;
        return $receipt;
    }

    private static function id(array $request): string {
        return hash('sha256',serialize($request));
    }

    // Axis names and the instructional context can change an entire
    // group of fields during page review. Do not spend a blind check
    // on a group which may need a different kind of answer.
    private static function pendingConcept(array $q): bool {
        // A single instrument reading can be retyped after comparing
        // the printed precision and scale with the original page.
        if (isset($q['diagram']['id']) && empty($q['parts']) &&
            preg_match('/\b(?:probe|thermometer|graduated cylinder)s?\b/iu',$q['prompt']??'')) return true;
        if (empty($q['parts'])) return false;
        if (preg_match('/\bkingdoms?\b/iu',$q['prompt']??'')) return true;
        if (!isset($q['diagram']['id'])) return false;
        foreach ($q['parts'] as $part) if (stemStudioHeatOfReaction($part['prompt']??'')) return true;
        return false;
    }

    public function take(array $request): ?array {
        if (!$this->replies) return null;
        $id=self::id($request);
        $result=$this->replies[$id]??null;
        unset($this->replies[$id]);
        return $result;
    }

    // A document fallback can collapse several printed fields into one.
    // Rebuild the original writer requests from this import only. A reply
    // is a proposed key, never an audit of the questions or their answers.
    public function fallbackDrafts(): array {
        if (!$this->transcribed || !$this->replies) return [];
        ksort($this->transcribed);
        $questions=array_merge(...array_column($this->transcribed,0));
        $copy=['questions'=>json_decode(json_encode($questions,JSON_THROW_ON_ERROR),true,80,JSON_THROW_ON_ERROR)];
        stemStudioMergeTableRows($copy);
        if (count($questions)!==count($copy['questions'])) return [];
        [$batches,$schema]=stemStudioWriterPlan($copy,false);
        $offered=[];
        foreach ($batches as $batch) {
            $request=stemStudioWriterRequest($copy['questions'],$batch,$schema);
            $reply=$this->take($request);
            if (!$reply || stemStudioApplyWriterBatch($copy,$batch,$reply,false)!==[]) continue;
            foreach ($batch as $entry) {
                $i=$entry['index'];
                $q=$copy['questions'][$i];
                if (($q['type']??null)==='multipart' && !stemStudioNeedsReference($q)) $offered[$i]=$q;
            }
        }
        return $offered;
    }

    // Called inside the verifier's metered operation. A hit has already
    // consumed a check. Undo only the second debit, exactly once, and
    // replay failures through the same retry policy as a normal solve.
    public function takeSolution(array $request): ?array {
        if (!$this->solutions) return null;
        $id=self::id($request);
        if (!isset($this->solutions[$id])) return null;
        [$budget,$reply]=$this->solutions[$id];
        unset($this->solutions[$id]);
        if ($budget!==StemStudioWorksheetModels::$importBudget) return null;
        ++$budget->checks;
        if ($reply instanceof Throwable) throw $reply;
        return $reply;
    }

    // For a fixed set of printed fields, solving from the student's view
    // does not depend on a writer's answer. Labels can become choices or
    // blanks, so leave these and all mutable layouts to the normal path.
    private static function blindRequests(array $questions,array $pending): array {
        if (!$pending || count($questions)>32 || count($questions)!==count($pending)) return [];
        $fields=[];
        foreach ($questions as $i=>$q) {
            $layout=$q['responseLayout']['fields']??[];
            if (!isset($pending[$i]) || !in_array($q['type']??null,['multipart','essay'],true) ||
                !$layout || isset($q['tableCells']) || !empty($q['sourceWarning']) ||
                !empty($q['answerVerified']) || stemStudioResponseSpaces($q)!==[] ||
                self::pendingConcept($q) || stemStudioOptionalParts($q) || stemStudioDependsOnProblem($q)) return [];
            $kinds=array_column($layout,'kind');
            if (in_array('drawing',$kinds,true)) continue;
            if (array_diff($kinds,['value','written']) || count($kinds)!==count($layout) ||
                count($layout)>12 || stemStudioBareAngleCrop($q)) return [];
            $problem=stemStudioBlindProblem($q,$i);
            if ($owner=stemStudioResponseOwner($q)) $problem['figureOwner']=$owner;
            $problem['requestedFields']=stemStudioSolverFields($q,stemStudioFieldRequests($q));
            if (count($problem['requestedFields'])!==count($layout)) return [];
            $fields[]=$problem;
        }
        $requests=[];
        $bytes=0;
        foreach (array_slice(stemStudioProblemGroups($fields,8,$questions),0,3) as $group) {
            [$request]=stemStudioBlindFieldRequest($questions,$group);
            if (($bytes+=strlen(serialize($request)))>3000000) break;
            $requests[]=$request;
        }
        return $requests;
    }

    private static function requests(array $questions,array $cards,bool $repair,array &$blind,?array &$preview=null): array {
        // A redrawn panel can have a stable, complete key request too.
        // Require its corresponding original. Wait on unplanned rows and
        // possible changes of field count.
        $defer=[];
        foreach ($questions as $i=>$q) {
            if (!empty($q['approved']) || isset($q['qid'])) return [];
            // These local solvers require a confirmed page. Before the
            // page audit they would look like unanswered writer work.
            if (!isset($q['diagram']) && is_string($q['prompt']??null) &&
                (StemStudioComplexProblem::solve($q['prompt']) || stemStudioSubstitutionProof($q['prompt']) ||
                    stemStudioInterestProof($q['prompt']))) return [];
            $visual=$cards[$i]['visual']??null;
            // An addressed table has its blanks in the text itself,
            // instead of responseLayout. Only schedule a complete grid
            // with an image and explicit, unsolved cells. Row merging
            // and an altered page still invalidate the writer request.
            $table=$visual==='table' && ($q['type']??null)==='essay' && isset($q['diagram']['id']) && is_string($q['prompt']??null) &&
                !isset($q['responseLayout']) && empty($q['sourceWarning']) && empty($q['referenceKey']) &&
                !empty(stemStudioSourceResponseTable($q['prompt'])['blanks']);
            $stable=isset($q['diagram']['source']) || isset($q['diagram']['originalCrop'])
                ? (in_array($q['diagram']['source']??null,['geometry-diagram','dot-plot','stem-and-leaf'],true) &&
                    !empty($q['diagram']['originalCrop']) &&
                    in_array($visual,['schematic','table','line-graph'],true))
                : in_array($visual,['none','schematic'],true);
            // A held writing area gets a whole-answer request even if the
            // individual spaces cannot be resolved until the box review.
            $held=($q['sourceWarning']??'')===stemStudioHeldCardNotice() && !isset($q['responseLayout']) &&
                in_array($q['type']??null,['essay','multipart'],true);
            $planned=empty($q['sourceWarning']) &&
                (!empty($q['responseLayout']['fields']) || ($q['type']??null)==='choices');
            // Some tables are givens, with separate questions below
            // them. Keep the full crop in the request. Wait for the
            // last audit on choices, where repairs can move the crop.
            // A changed image or field invalidates the whole batch.
            if (isset($q['diagram']['id']) && !isset($q['diagram']['source']) && !isset($q['diagram']['originalCrop'])) {
                if ($visual==='table' && $repair && ($q['type']??null)==='essay' && $held) $stable=true;
                if ($planned && !empty($q['responseLayout']['fields']) &&
                    ($q['responseLayout']['owner']??null)===0 && is_string($q['prompt']??null) &&
                    !array_filter(array_column($q['responseLayout']['fields'],'box')) &&
                    !array_diff(array_column($q['responseLayout']['fields'],'kind'),['value','written','label'])) {
                    if ($repair && in_array($visual,['table','line-graph'],true)) $stable=true;
                    if ($visual==='table' && preg_match_all('/^.*\|.*\|.*$/mu',$q['prompt'])>=2 &&
                        !preg_match('/(?:^|\h)(?:(?:\([a-d1-4]\)|[a-d][.)])\h+\S|[Ⓐ-Ⓓⓐ-ⓓ①-④])/imu',$q['prompt'])) $stable=true;
                }
            }
            if (isset($q['tableCells']) || (!$table && !($stable && ($planned || $held)))) $defer[$i]=true;
        }
        if (count($defer)===count($questions)) return [];
        $copy=['questions'=>json_decode(json_encode($questions,JSON_THROW_ON_ERROR),true,80,JSON_THROW_ON_ERROR)];
        stemStudioMergeTableRows($copy);
        if (count($copy['questions'])!==count($questions)) return [];
        [$batches,$schema]=stemStudioWriterPlan($copy,false);
        $requests=$seen=[];
        $bytes=0;
        foreach ($batches as $batch) {
            $next=array_column($batch,null,'index');
            if (array_intersect_key($seen,$next)) break;
            $seen+=$next;
            if (array_intersect_key($defer,$next)) continue;
            $request=stemStudioWriterRequest($copy['questions'],$batch,$schema);
            if (($bytes+=strlen(serialize($request)))>4000000) break;
            $requests[]=$request;
            // Queue at most half the allowance. The scheduler still
            // runs at most four transfers, including the page audits.
            if (count($requests)===6) break;
        }
        // When there is already a full wave of writers the next solves
        // are better scheduled together with their comparisons.
        if (!$repair && !$defer && count($requests)<=3 && count($requests)===count($batches)) {
            $blind=self::blindRequests($copy['questions'],$seen);
            if (!$blind && count($questions)<=32 && count($seen)===count($questions))
                $preview=[$copy,$batches,array_map(self::id(...),$requests)];
        }
        return $requests;
    }

    // An inventory with labels or choices cannot be solved until the
    // writer establishes the response types. If all writers have already
    // finished, use idle slots during the page audit for the same blind
    // problems. The temporary keys never enter a solver request. Only
    // takeSolution() on the exact final request can reuse the result.
    private function afterWriters(array $preview,ArrayObject $queue,StemStudioImportBudget $budget): void {
        if (!$this->auditing || $this->solutions || $budget->stopped || $budget->checks<24) return;
        [$copy,$batches,$ids]=$preview;
        // If reviewing the pages and writing the keys already took more
        // than a wave, repairs on one page can displace the other groups.
        if (count($batches)+count($this->transcribed)>4) return;
        $selectors=[];
        foreach ($copy['questions'] as $i=>$q) {
            if ($q['type']==='essay' &&
                preg_match_all('/^\h*'.STEM_STUDIO_OPTION_LABEL.'/imu',$q['prompt'])>=2) $selectors[$i]=$q;
        }
        foreach ($ids as $i=>$id) {
            if (empty($this->replies[$id]['keys']) ||
                stemStudioApplyWriterBatch($copy,$batches[$i],$this->replies[$id],false)!==[]) return;
        }
        $questions=$copy['questions'];
        $fields=$choices=$requests=[];
        foreach ($questions as $i=>$q) {
            // Match the complete consecutive choices against the response
            // content. A position letter or malformed list is insufficient.
            if (isset($selectors[$i])) {
                $plan=stemStudioInventoryOptionPlan($selectors[$i],$q['referenceKey']??'');
                if ($plan) $questions[$i]=$q=$plan;
                // A figure with a planned written or numeric response
                // can also contain a lettered list. Check after applying
                // the writer, which may have flagged ambiguous choices.
                elseif (!isset($q['diagram']) || !empty($q['sourceWarning']) ||
                    !stemStudioSingleNativeField($q) || stemStudioChoiceFigureLayout($q)) return;
            }
            if (!empty($q['approved']) || !empty($q['answerVerified']) || !empty($q['verified']) ||
                isset($q['tableCells']) || stemStudioNeedsReference($q) || stemStudioBareAngleCrop($q) ||
                stemStudioVerification($q)!==null) return;
            // A visual concept or a held table may need a different
            // answer path after the audit. Leave that task out of this
            // preview alone. The normal verifier still sees every item.
            if (self::pendingConcept($q)) {
                if ($q['type']!=='multipart' || stemStudioCheckableFields($q)) return;
                continue;
            }
            if ($q['type']==='essay' && !isset($q['responseLayout']) &&
                ($q['sourceWarning']??'')===stemStudioHeldCardNotice()) continue;
            if (stemStudioSamplingGuide($q)) continue;
            if (stemStudioCalculationConflict($q) && !stemStudioCheckableFields($q)) return;
            if ($q['type']==='choices') {
                if ((isset($selectors[$i]) && stemStudioChoiceFigureLayout($q)) ||
                    (!isset($q['diagram']) && stemStudioProposedKey($q)!==null))
                    $choices[]=stemStudioBlindProblem($q,$i);
            } elseif ($q['type']==='multipart' || stemStudioSingleNativeField($q)) {
                if (!stemStudioCheckableFields($q)) continue;
                // A confirmed label can gain a common name during page
                // review. It then goes to the guide audit, changing the
                // grouping of the other blind solves on this page.
                foreach ($q['parts']??[] as $part) {
                    if ($part['type']==='string' && stemStudioAcidSynonym($part,$q['prompt'])!==null) continue 2;
                }
                $problem=stemStudioBlindProblem($q,$i);
                if ($owner=stemStudioResponseOwner($q)) $problem['figureOwner']=$owner;
                $problem['requestedFields']=stemStudioSolverFields($q,stemStudioFieldRequests($q));
                if (count($problem['requestedFields'])>16) return;
                $fields[]=$problem;
            } else return;
        }
        foreach (stemStudioProblemGroups($fields,8,$questions) as $group)
            $requests[]=stemStudioBlindFieldRequest($questions,$group)[0];
        foreach (stemStudioProblemGroups($choices,8,$questions) as $group)
            $requests[]=stemStudioBlindRequest($group,stemStudioKeyImages($questions,$group));
        // Fill at most the three slots beside the page audit. The
        // remaining groups still run normally after page confirmation.
        $requests=array_slice($requests,0,3);
        if (strlen(serialize($requests))>3000000) return;
        if (count($this->scans)===1 && count($questions)>1) {
            $page=array_key_first($this->scans);
            if ($this->stableSpaces($questions,$page)) {
                $task=stemStudioPageSpaceTask($page,$this->scans,stemStudioSpaceInputs($questions,$page),$this->spaceReceipt);
                $queue[]=function () use ($task,$budget) {
                    if ($this->auditing && !$budget->stopped &&
                        ($budget->deadline===null || microtime(true)<$budget->deadline)) $task();
                };
            }
        }
        foreach ($this->solutionTasks($requests,$budget,$questions,$queue) as $task) $queue[]=$task;
    }

    private function stableSpaces(array $questions,int $page): bool {
        foreach ($questions as $q) {
            // Placing a confirmed field changes its coordinates, not the
            // text and key read by the counter. Recheck the exact cards
            // and page hash again after placement.
            $warning=$q['sourceWarning']??'';
            // A held card with a fixed provisional key cannot be
            // replanned until this reader has actually examined it.
            $held=!isset($q['responseLayout']) && !isset($q['sourceCheck']) &&
                (($warning===stemStudioHeldCardNotice() && ($q['type']??null)==='essay' &&
                    !empty($q['diagram']['id']) && !empty($q['referenceKey'])) ||
                    (str_starts_with($warning,stemStudioHeldCardNotice().' ') &&
                        ($q['type']??null)==='multipart' && !empty($q['parts']) &&
                        count(array_filter(array_column($q['parts'],'referenceKey'),'strlen'))===count($q['parts'])));
            if (($q['sourcePage']??null)!==$page || ($warning!=='' && !$held &&
                ($warning!==_('Check the answer positions on the figure before assigning.') ||
                    !stemStudioResponseSpaces($q))) || isset($q['sourceGridSeal']) ||
                !empty($q['writerDrafts']) || stemStudioOptionalParts($q) || stemStudioDependsOnProblem($q) ||
                in_array('drawing',array_column($q['responseLayout']['fields']??[],'kind'),true)) return false;
            foreach ($q['parts']??[$q] as $i=>$part) {
                if (!in_array($part['type'],['essay','choices','string','number'],true)) return false;
                if ($part['type']==='number' && stemStudioUnroundedAngle(
                    stemStudioFieldDirections(stemStudioFieldGradingPrompt($q,$i)),$part['number'])) return false;
                if ($part['type']==='essay' && (stemStudioEquationPending($part) ||
                    stemStudioSpaceQuantityPending($q,$part,$i) || stemStudioPromptTable($part['prompt'],1))) return false;
            }
        }
        return true;
    }

    private function tasks(array $questions,array $cards,bool $repair,ArrayObject $queue): array {
        $budget=StemStudioWorksheetModels::$importBudget;
        if (!$budget || $budget->stopped || $budget->writers<6 || (!$repair && $this->replies) ||
            count($questions)>100 || StemStudioWorksheetModels::canReview()) return [];
        try {
            $blind=[];
            $requests=self::requests($questions,$cards,$repair,$blind,$preview);
        } catch (RuntimeException|InvalidArgumentException|JsonException|ValueError $e) {
            if ($e instanceof StemStudioConflict || $e instanceof PDOException) throw $e;
            return [];
        }
        // A page repair must pass a new visual audit. Use that interval
        // only for one changed batch, never for an identical request
        // (including work still in flight on a different page). Keep
        // at least half of the full allowance for the normal writer.
        if ($repair) {
            if (!$this->scheduled || count($this->scheduled)>=6) return [];
            $requests=array_filter($requests,fn($r)=>!isset($this->scheduled[self::id($r)]));
            if (count($requests)!==1) return [];
        }
        $tasks=[];
        // The audits start first. Count every actual writer attempt,
        // including a draft discarded after a page repair or a throttle.
        $pending=count($requests);
        foreach (array_slice($requests,0,intdiv($budget->writers,2)) as $request) {
            $id=self::id($request);
            $this->scheduled[$id]=true;
            $tasks[]=function () use ($request,$budget,$id,&$pending,$preview,$queue) {
                if ($budget->stopped || $budget->writers<=0) return;
                --$budget->writers;
                try {
                    $this->replies[$id]=stemStudioModel(...$request);
                } catch (RuntimeException|InvalidArgumentException $error) {
                    if ($error instanceof StemStudioConflict || $error instanceof PDOException) throw $error;
                    StemStudioWorksheetModels::stopOnThrottle($error);
                    $this->replies[$id]=[];
                }
                if (!--$pending && $preview && count($this->scheduled)===count($preview[1])) {
                    try {
                        $this->afterWriters($preview,$queue,$budget);
                    } catch (RuntimeException|InvalidArgumentException|JsonException|TypeError|ValueError $e) {
                        if ($e instanceof StemStudioConflict || $e instanceof PDOException) throw $e;
                        // An incomplete preview simply leaves the ordinary verifier in charge.
                    }
                }
            };
        }
        // Page audits and writers always have the first slots. A changed
        // page, figure, ordering, prompt, field plan, schema or role will
        // discard the early result. Its request still counts either way.
        if ($blind && count($tasks)===count($requests)) array_push($tasks,...$this->solutionTasks($blind,$budget));
        return $tasks;
    }

    // Only an unkeyed short answer is stable across choice restoration.
    // A flattened choice or matching bank can look like a plain essay at
    // this point, which is why we also require the renderer transcript.
    public static function plainTextPage(array $questions,array $trace): bool {
        $rows=$trace['pages'][0]['questions']??null;
        if (!is_array($rows) || !array_is_list($rows) || count($rows)!==count($questions) ||
            count($rows)<4 || count($rows)>16 || array_column($questions,'referenceKey')) return false;
        foreach ($rows as $row) {
            $kind=$row['kind']??null;
            if (!is_array($kind) || array_keys($kind)!==['Short'] || !is_array($kind['Short']) ||
                ($kind['Short']['sample']??'')!=='' || !empty($row['image']) || !empty($row['figure'])) return false;
        }
        return true;
    }

    // One short text-only page, no figures or mutable response plans.
    // The writer may choose a mathematical answer type, but the blind
    // problem is still just the student's exact text. Queue the solves
    // behind all first-pass key requests in the same four-slot scheduler.
    public function textTasks(array $questions,array $batches): array {
        $budget=StemStudioWorksheetModels::$importBudget;
        if (!$budget || $budget->stopped || $this->scheduled || $this->solutions || !$batches ||
            count($batches)>2 || $budget->writers<count($batches) || count($questions)<4 ||
            count($questions)>16 || !StemStudioParallel::enabled() || StemStudioWorksheetModels::canReview()) return [];
        $pending=array_merge(...$batches);
        if (count($pending)!==count($questions) || array_column($pending,'index')!==array_keys($questions)) return [];
        $problems=[];
        foreach ($questions as $i=>$q) {
            if (($q['type']??null)!=='essay' || ($q['worksheetImport']??null)!==true ||
                !empty($q['verified']) || !empty($q['answerVerified']) || !empty($q['approved']) ||
                array_diff(array_keys($q),['type','worksheetImport','sourcePage','sourceLabel','title','prompt',
                    'points','verified','answerVerified','verification','approved']) ||
                !is_string($q['prompt']??null) || isset($pending[$i]['requestedFields']) ||
                stemStudioOptionalParts($q) || stemStudioDependsOnProblem($q)) return [];
            $problems[]=stemStudioBlindProblem($q,$i);
        }
        $groups=stemStudioProblemGroups($problems,8,$questions);
        if (count($groups)>4-count($batches)) return [];
        return $this->solutionTasks(array_map(static fn($g)=>stemStudioBlindRequest($g,null),$groups),$budget);
    }

    // A blind solve that finishes before a single page audit can start
    // its comparison in a free slot. Run the ordinary pairing rules on
    // the detached draft. A new crop, key, order or field invalidates the
    // full request. Only the final verifier interprets the comparison.
    private function comparison(array $questions,array $group,array $reply): array {
        if (isset($group[0]['requestedFields'])) {
            if (stemStudioTriangleEvidence($questions,$group)) return [];
            // The page review can license a singular/plural unit name.
            // It changes the proposed key but not the blind problem.
            foreach ($group as $problem) {
                if (preg_match('/\bis measured in\b.*\(symbol /isu',$problem['question'])) return [];
            }
            $solutions=stemStudioFieldResults($reply,$group,false);
            [$pairs]=stemStudioFieldPairs($questions,$group)($group,$solutions);
            if (!$pairs || stemStudioRiderBatch($pairs) || stemStudioTriangleEvidence($questions,$pairs)) return [];
            return stemStudioFieldComparisonRequest($questions,$pairs,$this->scans);
        }
        $solutions=stemStudioReadSolutions($reply,$group);
        $request=stemStudioSolutionComparisonRequest($questions,$group,$solutions);
        if ($request) $request[]=stemStudioPageEvidence($questions,$request[1]['pairs'],$this->scans);
        return $request;
    }

    private function solutionTasks(array $requests,StemStudioImportBudget $budget,array $questions=[],
            ?ArrayObject $queue=null): array {
        if ($budget->checks<24 || stemStudioAnswerSeal([])===null ||
            !StemStudioWorksheetModels::independent(stemStudioModelSettings()['document']) ||
            !stemStudioModelReady('hint') || !stemStudioModelReady('draft')) return [];
        $tasks=[];
        foreach ($requests as $request) {
            $tasks[]=function () use ($budget,$request,$questions,$queue) {
                $result=$this->read($budget,$request);
                if (!$queue || !$questions || !$result || !$this->auditing || count($this->scans)!==1 ||
                    $budget->stopped || $budget->checks<20 || empty($request[1]['problems'])) return;
                try {
                    $compare=$this->comparison($questions,$request[1]['problems'],$result);
                    // The box reader and the other blind groups go first.
                    if ($compare) $queue[]=function () use ($budget,$compare) {
                        if ($this->auditing && $budget->checks>=20 && !isset($this->solutions[self::id($compare)]))
                            $this->read($budget,$compare);
                    };
                } catch (RuntimeException|InvalidArgumentException|JsonException|ValueError|TypeError $e) {
                    if ($e instanceof StemStudioConflict || $e instanceof PDOException) throw $e;
                    // An incomplete solve stays on the normal review path.
                }
            };
        }
        return $tasks;
    }

    private function read(StemStudioImportBudget $budget,array $request): ?array {
        if ($budget->stopped || $budget->checks<=0 ||
            ($budget->deadline!==null && microtime(true)>=$budget->deadline)) return null;
        --$budget->checks;
        try {
            $result=stemStudioModel(...$request);
        } catch (RuntimeException|InvalidArgumentException|JsonException|ValueError|TypeError $e) {
            if ($e instanceof StemStudioConflict || $e instanceof PDOException) throw $e;
            StemStudioWorksheetModels::stopOnThrottle($e);
            $result=$e;
        }
        $this->solutions[self::id($request)]=[$budget,$result];
        return is_array($result)?$result:null;
    }

    public function audit(Closure $audit): array {
        ++$this->auditing;
        try {
            return $audit();
        } finally {
            --$this->auditing;
        }
    }

    public function alongside(array $questions,array $cards,Closure $audit,bool $repair=false): array {
        $queue=new ArrayObject([fn()=>$this->audit($audit)]);
        if (!StemStudioParallel::enabled() || !($tasks=$this->tasks($questions,$cards,$repair,$queue))) return $audit();
        foreach ($tasks as $task) $queue[]=$task;
        $result=[];
        foreach (StemStudioParallel::groups($queue,static fn($job)=>$job(),4) as $i=>$reply)
            if ($i===0) $result=$reply;
        return $result;
    }

    // Wait for all transcriptions so both indices and cross-page writer
    // batches use the original document order. Append to the outer queue
    // instead of nesting schedulers or exceeding four active transfers.
    public function collect(int $page,int $count,ArrayObject $queue,array $questions,array $cards,bool $repair=false): void {
        $this->transcribed[$page]=[$questions,$cards];
        if (count($this->transcribed)!==$count) return;
        ksort($this->transcribed);
        $all=array_merge(...array_column($this->transcribed,0));
        $layouts=array_merge(...array_column($this->transcribed,1));
        foreach ($this->tasks($all,$layouts,$repair,$queue) as $job) $queue[]=$job;
    }
}

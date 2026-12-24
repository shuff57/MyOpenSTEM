// Recover the shape of one increasing-X polyline from a worksheet crop.
// The teacher supplies the axis labels, scales and meaning. This module has
// no access to the question, answers, saved drawings or grading settings.

// Horizontal and vertical rules expressed in the original pixel coordinates.
function rules({width,height,gray},vertical,cut) {
    const length=vertical?height:width,depth=vertical?width:height;
    const step=vertical?width:1,rows=[];
    for (let u=0;u<depth;u++) {
        let start=-1,last=-1,lo=0,hi=0;
        for (let i=0,k=vertical?u:u*width;i<length;i++,k+=step) {
            if (gray[k]>cut) continue;
            if (start===-1 || i-last>3) start=i;
            last=i;
            if (i-start>hi-lo) {lo=start;hi=i;}
        }
        if (hi-lo<0.32*length) continue;
        const prev=rows.at(-1);
        if (prev && prev.end===u-1 && Math.abs(prev.lo-lo)+Math.abs(prev.hi-hi)<length*.15) {
            prev.end=u;
            prev.at=Math.round((prev.start+u)/2);
            if (hi-lo>prev.hi-prev.lo) Object.assign(prev,{lo,hi});
        } else rows.push({start:u,end:u,at:u,lo,hi});
    }
    return rows.filter(r=>r.end-r.start<depth*.05);
}

// A line often ends in an arrow after the last labelled tick. Use a regular
// run of tick marks protruding outside the axes, ignoring the arrowhead.
function ticks(image,frame,vertical,inside,wide) {
    const {width,height,gray}=image,{left,right,top,bottom}=frame;
    const span=vertical?bottom-top:right-left;
    const marks=[];
    let start=-1;
    for (let i=1;i<=span+1;i++) {
        let ink=0;
        if (i<=span) for (let j=2;j<=9;j++) {
            const d=inside?-j:j;
            const x=vertical?left-d:left+i,y=vertical?bottom-i:bottom+d;
            if (x<0 || x>=width || y<0 || y>=height) break;
            if (gray[y*width+x]<175) ink++;
            else if (j>2) break;
        }
        if (ink>=2) {
            if (start===-1) start=i;
        } else if (start!==-1) {
            const mark=(start+i-1)/2;
            if (i-start<=Math.max(5,span*.012)) marks.push(mark);
            else if (i-start<=Math.max(14,span*.04)) wide.push(mark);
            start=-1;
        }
    }
    return marks;
}

// null leaves the next source of evidence available. A zero length
// signals conflicting marks and requires manual calibration.
function axisLength(span,marks,wide=[]) {
    let best=0,length=null;
    if (marks.length<3 || marks.length>70) return null;
    for (const end of marks) {
        if (end<span*.76) continue;
        for (let n=3;n<=Math.min(40,marks.length+1);n++) {
            const step=end/n,dist=Math.max(2.25,step*.04);
            if (step<7) continue;
            let found=0;
            for (let i=1;i<n;i++)
                if (marks.some(mark=>Math.abs(mark-i*step)<=dist)) found++;
            if (found<n-1 || found<marks.length*.6-1 || found<=best) continue;
            best=found;
            length=Math.round(end);
            // A printed dot can cover the penultimate tick. Do not clip
            // the axis two intervals before another regular end mark.
            const later=marks.find(v=>Math.abs(v-end-2*step)<=dist);
            if (later && !marks.some(v=>Math.abs(v-end-step)<=dist)) {
                if (later!==marks.at(-1) || !wide.some(v=>Math.abs(v-end-step)<=dist)) return 0;
                return Math.round(later);
            }
            // A label touching the final tick can widen it beyond the
            // regular marks. With no later tick to confirm the scale,
            // require alignment instead of cutting a whole interval off.
            if (end===marks.at(-1) && span-end>=step*.75 &&
                wide.some(v=>Math.abs(v-end-step)<=Math.max(3,dist))) return 0;
        }
    }
    return length;
}

// Some printed sheets have grid lines instead of individual tick marks.
// Require a regular series beginning at the origin. A single dashed guide
// or a long horizontal portion of the data must not rescale the graph.
function ruleLength(image,frame,vertical) {
    const {left,right,top,bottom}=frame;
    const span=vertical?bottom-top:right-left;
    for (const inside of [false,true]) {
        const wide=[];
        const marks=ticks(image,frame,vertical,inside,wide);
        const size=axisLength(span,marks,wide);
        if (size!==null) return size;
    }
    const locations=[];
    for (const cut of [186,220,230,242]) {
        const a=vertical?left:top,b=vertical?right:bottom;
        const marks=rules(image,!vertical,cut)
            .filter(r=>r.hi-r.lo>=(b-a)*.45 && r.lo<=a+.35*(b-a) && r.hi<=b+.12*(b-a))
            .map(r=>vertical?bottom-r.at:r.at-left).filter(v=>v>4 && v<=span);
        locations.push(...marks);
    }
    // Pale rules disappear at different levels. Merge repeated detections
    // of the same rule before looking for the longest regular sequence.
    const groups=[];
    for (const location of locations.sort((a,b)=>a-b)) {
        if (!groups.length || location-groups.at(-1)[0]>3) groups.push([]);
        groups.at(-1).push(location);
    }
    const ticksFound=groups.map(g=>g[Math.floor(g.length/2)]);
    return ticksFound.length>=4?(axisLength(span,ticksFound)??span):span;
}

function plotFrame(image) {
    const {width:w,height:h}=image;
    const horizontal=rules(image,false,165),vertical=rules(image,true,165);
    let best=0,frame;
    for (const x of horizontal) for (const y of vertical) {
        const left=y.at,bottom=x.at;
        if (Math.abs(x.lo-left)>w*.08 || Math.abs(y.hi-bottom)>h*.08) continue;
        const size=(x.hi-left)*(bottom-y.lo);
        if (size>w*h*.14 && size>best) {
            best=size;
            frame={left,bottom,top:y.lo,right:x.hi};
        }
    }
    if (!frame || frame.right-frame.left<50 || frame.bottom-frame.top<35) return null;
    // A tilted axis may appear as several overlapping runs. A nearby
    // continuation past the chosen edge means this frame cuts off data.
    if (horizontal.some(r=>Math.abs(r.at-frame.bottom)<=3 && r.lo<=frame.right && r.hi>frame.right+w*.08) ||
        vertical.some(r=>Math.abs(r.at-frame.left)<=3 && r.hi>=frame.top && r.lo<frame.top-h*.08)) return null;
    const x=ruleLength(image,frame,false),y=ruleLength(image,frame,true);
    if (!x || !y) return null;
    frame.right=frame.left+x;
    frame.top=frame.bottom-y;
    return frame;
}

// Remove only the rows and columns that are ruled across almost the whole
// plot. Local horizontal runs can be important data, e.g. a period at rest.
function foreground(image,frame,cut,exclude=null,path=null) {
    const {width,height,gray}=image,{left,top,right,bottom}=frame;
    const xs=new Uint16Array(width),ys=new Uint16Array(height);
    const remaining=exclude?new Uint16Array(height):null;
    let count=0;
    for (let x=left;x<=right;x++) for (let y=top;y<=bottom;y++) {
        if (gray[y*width+x]>cut) continue;
        xs[x]++;
        ys[y]++;
        if (exclude && !exclude(x,y)) remaining[y]++;
        count++;
    }
    if (count>(right-left)*(bottom-top)*.46) return null;
    const lineX=.74*(bottom-top),lineY=.74*(right-left);
    // Check sustained rows outside the candidate line before stripping
    // the grid. A lone rule (or a heavy rule among thin ones) can be a
    // constant series. Ignore the top and bottom frame.
    if (remaining) {
        const bands=[];
        let heavy=0,run=0;
        for (let y=top+3;y<bottom-2;y++) {
            run=remaining[y]>=lineY?run+1:0;
            if (run===1) bands.push(y);
            if (run===2) heavy++;
        }
        // At the extra pale-ink check a single broad horizontal band
        // can be a separate series. Retain the band for the stroke test.
        if (cut===224 && heavy===1) {
            const start=bands.find(y=>remaining[y+1]>=lineY);
            let end=start;
            while (end<bottom-2 && remaining[end]>=lineY) end++;
            if (end-start<=7) {
                ys.fill(0,start,end);
                bands.splice(bands.indexOf(start),1);
                heavy=0;
            }
        }
        if ((bands.length && bands.length<3) || (heavy && heavy<3)) return null;
        if (bands.length) {
            // Three horizontal strokes do not on their own prove regular
            // graph paper. A long plateau can cover one real rule. Verify
            // that the missing ruling exists before counting it.
            const regular=n=>{
                const step=(bottom-top)/n;
                const tolerance=Math.min(3,step*.2);
                if (bands.some(y=>Math.abs((y-top)-Math.round((y-top)/step)*step)>tolerance)) return false;
                for (let i=1;i<n;i++) {
                    const y=top+i*step;
                    let present=false;
                    for (let j=Math.ceil(y-tolerance);j<=y+tolerance;j++) if (ys[j]>=lineY) present=true;
                    if (!present) return false;
                }
                return true;
            };
            if (!regular(bands.length+1) && !regular(bands.length+2)) return null;
        }
    }
    // The center of a two-pixel printed axis may be on its paler row.
    // Eliminate its fringe before counting secondary series. Otherwise a
    // line that ends on the axis can appear to continue all the way across.
    const axisY=ys[bottom]>=lineY || ys[bottom-1]>=lineY || ys[bottom-2]>=lineY;
    const axisX=xs[left]>=lineX || xs[left+1]>=lineX || xs[left+2]>=lineX;
    const columns=[];
    let crowded=0;
    for (let x=left;x<=right;x++) {
        const column=[];
        columns.push(column);
        if (xs[x]>=lineX || (axisX && x<=left+1)) continue;
        // Along a steep edge, a normal pen stroke can occupy a long
        // vertical run. Retain it only for the check outside the trace.
        const outside=path && (x<path[0].x || x>path.at(-1).x);
        const limit=(outside ? .32 : .16)*(bottom-top);
        let start=-1;
        for (let y=top;y<=bottom+1;y++) {
            const dark=y<=bottom && (!axisY || y<bottom-1) && ys[y]<lineY && gray[y*width+x]<=cut;
            if (dark) {
                if (start<0) start=y;
            } else if (start>=0) {
                const center=(start+y-1)/2;
                if (y-start<limit && !exclude?.(x,center))
                    column.push({x,y:center,weight:1+Math.min(6,y-start)*.04,thickness:y-start});
                start=-1;
            }
        }
        // A vertical dashed guide can create dozens of dark runs in a
        // single column. Let the trace cross that short gap like a grid line.
        if (column.length>16) { column.length=0; continue; }
        if (column.length>1 && column.at(-1).y-column[0].y>(bottom-top)*.05) crowded++;
    }
    if (crowded>columns.length*.36) return null;
    return columns;
}

// Join dark runs across neighboring columns. Short gaps over grid lines are
// allowed, but a disconnected label or second series must not drive the fit.
function longestTrace(columns,minimum=columns.length*.48,gap=Math.max(5,Math.round(columns.length*.015)),coverage=.73) {
    let best;
    for (let i=0;i<columns.length;i++) for (const point of columns[i]) {
        point.score=point.weight;
        for (let j=i-1;j>=Math.max(0,i-gap);j--) for (const p of columns[j]) {
            const dx=i-j,dy=point.y-p.y,slope=dy/dx;
            // A steep stroke on a tall graph crosses more than four rows
            // per pixel of run. It must leave a matching vertical ink run.
            if (Math.abs(slope)>Math.min(10,3.5+(point.thickness+p.thickness)/2)) continue;
            const change=Math.abs(slope-(p.slope??slope));
            const score=p.score+point.weight-.25*(dx-1)-.08*Math.abs(dy)-.18*change;
            if (score>point.score) {
                point.score=score;
                point.slope=slope;
                point.previous=p;
            }
        }
        if (!best || point.score>best.score) best=point;
    }
    const path=[];
    for (let p=best;p;p=p.previous) path.push({x:p.x,y:p.y});
    const span=path[0]?.x-path.at(-1)?.x;
    if (!path.length || span<minimum || path.length<span*coverage) return null;
    return path.reverse();
}

// Split at bends, then intersect best-fit line segments to recover the
// corners hidden under the printed markers.
function bends(path,tol) {
    const keep=[0,path.length-1];
    for (let i=0;i<keep.length-1;) {
        const a=path[keep[i]],b=path[keep[i+1]];
        const dx=b.x-a.x,dy=b.y-a.y;
        let error=tol*Math.hypot(dx,dy),split;
        for (let k=keep[i]+3;k<=keep[i+1]-3;k++) {
            const p=path[k],distance=Math.abs(dx*(p.y-a.y)-dy*(p.x-a.x));
            if (distance>error) {error=distance;split=k;}
        }
        if (split===undefined) { i++; continue; }
        keep.splice(i+1,0,split);
        if (keep.length>20) return null;
    }
    return keep;
}

function fit(path,from,to) {
    let x=0,y=0,xx=0,xy=0,n=0;
    const trim=Math.min(7,Math.floor((to-from)*.15));
    for (let i=from+trim;i<=to-trim;i++) {
        const p=path[i];
        x+=p.x;
        y+=p.y;
        xx+=p.x*p.x;
        xy+=p.x*p.y;
        n++;
    }
    const m=(n*xy-x*y)/(n*xx-x*x);
    return {m,b:(y-m*x)/n};
}

function corners(path,frame,image) {
    const {left,top,right,bottom}=frame;
    const tol=Math.max(2.5,Math.min(right-left,bottom-top)*.009);
    const smooth=path.map((p,i)=>{
        const ys=path.slice(Math.max(0,i-2),i+3).map(p=>p.y).sort((a,b)=>a-b);
        return {x:p.x,y:ys[Math.floor(ys.length/2)]};
    });
    const keep=bends(smooth,tol);
    if (!keep) return null;
    // At an axis intercept a letter, arrowhead or short segment of a
    // guide can form a small spur. Only trim a terminal spur whose turns
    // are clustered right beside a much longer approaching segment.
    for (const first of [true,false]) {
        if (keep.length<4) break;
        const order=first?keep.slice().reverse():keep;
        const [start,axis,turn,end]=order.slice(-4).map(i=>smooth[i]);
        if (bottom-axis.y<=tol*2.2 && bottom-start.y>(bottom-top)*.2 &&
            Math.abs(end.x-axis.x)<(right-left)*.055 &&
            Math.max(bottom-end.y,bottom-turn.y)<(bottom-top)*.095 &&
            Math.abs(end.y-turn.y)<tol*1.5) {
            keep.splice(first?0:keep.length-2,2);
        }
    }
    // A printed dot clipped by an axis can look like a very short horizontal
    // segment. Test it only at the two ends, where the axis cuts the marker.
    for (const first of [true,false]) {
        if (keep.length<3) break;
        const end=smooth[first?keep[0]:keep.at(-1)];
        const next=smooth[first?keep[1]:keep.at(-2)];
        if (Math.min(end.y-top,bottom-end.y)<tol*2 && Math.abs(next.x-end.x)<tol*7 &&
            Math.abs(next.y-end.y)<tol*3) keep.splice(first?1:keep.length-2,1);
    }
    // The two sides of a sharp peak can be separated by a few pixels by
    // the stroke itself. Fit both sides to their common intersection.
    for (let i=1;i<keep.length-2;i++) {
        const a=smooth[keep[i]],b=smooth[keep[i+1]];
        if (Math.hypot(a.x-b.x,a.y-b.y)>tol*2.5) continue;
        keep.splice(i,2,Math.round((keep[i]+keep[i+1])/2));
    }
    if (keep.some((k,i)=>i && path[k].x-path[keep[i-1]].x<Math.max(4,(right-left)*.018)))
        return null;

    // A blurred stroke can create an extra split. Refit as one if the
    // two slopes and their join agree to subpixel precision.
    for (let i=1;i<keep.length-1;i++) {
        const u=keep[i-1],v=keep[i],w=keep[i+1];
        const a=fit(smooth,u,v),b=fit(smooth,v,w);
        const x=smooth[v].x;
        const reach=Math.min(x-smooth[u].x,smooth[w].x-x);
        if (Math.abs(a.m-b.m)*reach<.5 && Math.abs((a.m-b.m)*x+a.b-b.b)<1) {
            keep.splice(i,1);
            i=Math.max(0,i-2);
        }
    }
    const lines=keep.slice(1).map((k,i)=>fit(smooth,keep[i],k));
    const clamp=(value,low,high)=>Math.min(high,Math.max(low,value));
    const points=keep.map((k,i)=>{
        const prior=lines[i-1],after=lines[i];
        let {x}=path[k];
        if (prior && after) {
            const at=(prior.b-after.b)/(after.m-prior.m);
            if (Math.abs(x-at)<tol*3) x=at;
        } else if (!prior && x-left<=tol*2.2) x=left;
        else if (!after && right-x<=tol*2.2) x=right;
        const line=after || prior;
        let y=line.m*x+line.b;
        if ((!prior || !after) && bottom-y<tol*2.2 && Math.abs(line.m)>.5) {
            const at=(bottom-line.b)/line.m;
            if (Math.abs(x-at)<tol*2.5 && x!==left && x!==right) x=at;
            y=bottom;
        }
        return {x:clamp(x,left,right),y:clamp(y,top,bottom)};
    });
    // Levelling straightens the axes but perspective can still move a
    // steep endpoint to the other side of the frame. Leave it for manual
    // placement if snapping would extrapolate or clip a continuing stroke.
    if (image.matrix || image.projection) for (const first of [true,false]) {
        const edge=first?left:right,sign=first?-1:1;
        if ((first?points[0]:points.at(-1)).x!==edge) continue;
        const line=first?lines[0]:lines.at(-1);
        const gap=Math.abs(edge-(first?path[0]:path.at(-1)).x);
        if (gap>2 && Math.abs(gap*line.m)>4) return null;
        // Check well beyond a terminal dot or the fringe of the axis.
        if (Math.abs(line.m)<2) continue;
        const beyond=d=>{
            const x=edge+sign*d,y=Math.round(line.m*x+line.b);
            if (x<0 || x>=image.width || y<2 || y>=image.height-2) return false;
            for (let j=y-2;j<=y+2;j++) if (image.gray[j*image.width+x]<150) return true;
            return false;
        };
        if ([3,4,5,6].every(beyond)) return null;
    }
    const ys=points.map(p=>p.y);
    if (Math.max(...ys)-Math.min(...ys)<.06*(bottom-top) ||
        points.some((p,i)=>!Number.isFinite(p.y) || i && p.x<=points[i-1].x)) return null;
    return points;
}

// A dense scan pattern can fill half the pixels with regularly spaced,
// single-pixel rows. Strip only the repeated background tone. Ink crossing
// these rules must remain available for the separate-series check.
function denseRuling(image,{left,right,top,bottom},cut) {
    const {width,gray}=image;
    if (cut<=140) return;
    const rows=[],tones=new Uint32Array(256);
    for (let y=top+2;y<bottom-1;y++) {
        let count=0;
        for (let x=left;x<=right;x++) if (gray[width*y+x]<=cut) count++;
        if (count<(right-left+1)*.98) continue;
        rows.push(y);
        for (let x=left;x<=right;x++) tones[gray[width*y+x]]++;
    }
    if (rows.length<12) return;
    const spacing=rows[1]-rows[0];
    if (spacing<2 || spacing>4 || rows[0]-top>spacing+1 || bottom-rows.at(-1)>spacing+1 ||
        rows.some((y,i)=>y!==rows[0]+i*spacing)) return;
    const tone=tones.indexOf(Math.max(...tones));
    if (tone<=140 || tone>cut || tones[tone] < rows.length*(right-left+1)*.9) return;
    const cleaned=gray.slice();
    for (const y of rows) for (let x=left;x<=right;x++) {
        const i=width*y+x;
        if (gray[i]===tone) cleaned[i]=255;
    }
    return {...image,gray:cleaned};
}

// On resampled graph paper only a few rules may cross the ordinary
// contrast threshold. Require a full, evenly spaced grid in BOTH directions
// at a lighter threshold before discounting its pale, narrow fringe.
function fadedGrid(image,frame) {
    const {left,right,top,bottom}=frame;
    const {width,gray}=image;
    const cleaned=gray.slice();
    for (const vertical of [true,false]) {
        const [lo,hi,from,to]=vertical?[left,right,top,bottom]:[top,bottom,left,right];
        const lines=rules(image,vertical,232).filter(r=>r.at>lo+3 && r.at<hi-3 &&
            r.lo<=from+3 && r.hi>=to-3);
        const spacing=(hi-lo)/(lines.length+1);
        if (lines.length<5 || spacing<12) return;
        let pale=0,middle=0,outside=0;
        for (const [i,line] of lines.entries()) {
            const {start,end}=line;
            if (end-start>2 || Math.abs((start+end)/2-lo-(i+1)*spacing)>Math.min(2.5,spacing*.08)) return;
            // Some rules meet a tick or a label outside the graph. If the
            // majority continue beyond the frame the last tick is uncertain.
            if (Math.max(from-line.lo,line.hi-to)>(to-from)*.03) outside++;
            let solid=0,medium=0,thick=0;
            for (let v=from;v<=to;v++) {
                let darkest=255,ink=0;
                for (let u=start;u<=end;u++) {
                    const k=vertical?v*width+u:u*width+v;
                    darkest=Math.min(darkest,gray[k]);
                    if (gray[k]<=195) ink++;
                    if (gray[k]>=172) cleaned[k]=255;
                }
                if (darkest<172) solid++;
                if (darkest<=195) medium++;
                if (ink>1) thick++;
            }
            // Keep a bold series on top of a ruling in manual review.
            if (solid>(to-from)*.15 || thick>(to-from)*.5) return;
            if (medium>(to-from)*.74) {
                // An isolated one-pixel rule has no resampling fringe.
                if (start===end) return;
                middle++;
            }
            if (medium<(to-from)*.25) pale++;
        }
        if (pale<2 || middle<2 || outside*2>=lines.length) return;
    }
    return {...image,gray:cleaned};
}

// A steep terminal run can end before it accrues enough horizontal score
// to extend the main path. Check the outer strips in the other direction.
function steepTail(columns,frame,path) {
    const span=frame.bottom-frame.top;
    const min=Math.max(24,span*.12);
    for (const sign of [-1,1]) {
        const end=sign<0?path[0]:path.at(-1);
        const start=end.x-frame.left;
        const room=Math.min(36,sign<0?start:columns.length-start-1);
        if (room<6) continue;
        let occupied=0;
        for (let k=1;k<=room;k++) if (columns[start+k*sign].length) occupied++;
        if (occupied<5) continue;
        const rows=Array.from({length:span+1},()=>[]);
        for (let k=1;k<=room;k++) {
            for (const p of columns[start+k*sign]) {
                const lo=p.y-(p.thickness-1)/2-frame.top;
                for (let y=lo;y<lo+p.thickness;y++) {
                    const last=rows[y].at(-1);
                    if (last && last.edge===k-1) {
                        last.edge=k;
                        last.thickness++;
                        last.y+=.5;
                    } else rows[y].push({x:y,y:k,edge:k,weight:1,thickness:1});
                }
            }
        }
        // Require a sustained diagonal. A single vertical rule or a dot
        // cannot establish that the line continues past this endpoint.
        const vertical=longestTrace(rows,min,3);
        if (!vertical) continue;
        const xs=vertical.map(p=>p.y);
        const dx=Math.max(...xs)-Math.min(...xs);
        const dy=vertical.at(-1).x-vertical[0].x;
        if (dx>=4 && dy>=dx*2 && vertical.length>=dy*.83) return true;
    }
    return false;
}

// A bright second color can fall above both ink thresholds. A dashed
// series can also leave gaps wider than a grid line. Do not use that ink
// to infer points. Check for a broad stroke or repeated oblique dashes,
// allowing for thin grid lines and horizontal or vertical dashed guides.
function secondLine(columns,width,height,left) {
    const line=longestTrace(columns,Math.max(44,width*.18),12,.4);
    if (!line) return false;
    if (line.length>=(line.at(-1).x-line[0].x)*.88 &&
        line.filter(p=>columns[p.x-left].some(q=>q.y===p.y && q.thickness>=2)).length>line.length*.72)
        return true;
    if (Math.abs(line[0].y-line.at(-1).y)<Math.max(12,height*.08)) return false;
    const {m,b}=fit(line,0,line.length-1);
    return line.filter(p=>Math.abs(m*p.x+b-p.y)<3).length>=line.length*.8;
}

// A gap can make a long fragment look like the whole plotted line. Look
// for a second sustained stroke, including ink too pale for the first pass.
// A short label or a dashed horizontal/vertical guide is not enough.
function otherStroke(image,frame,path,cut) {
    const width=frame.right-frame.left,height=frame.bottom-frame.top;
    // A dashed guide can join a level segment and invent an earlier start
    // or later finish. Check both ends for repeated gaps, not the single
    // interruption expected where a stroke crosses a grid line.
    for (const direction of [1,-1]) {
        const first=direction===1?0:path.length-1;
        let breaks=0,missing=0;
        for (let i=first+direction;i>=0 && i<path.length;i+=direction) {
            const span=Math.abs(path[i].x-path[first].x);
            if (span>width*.15 || Math.abs(path[i].y-path[first].y)>3) break;
            const gap=Math.abs(path[i].x-path[i-direction].x)-1;
            if (gap<3) continue;
            missing+=gap;
            if (++breaks>=2 && missing>span*.25) return true;
        }
    }
    const trace=new Array(image.width);
    for (const p of path) trace[p.x]=p.y;
    const margin=Math.max(3,height*.015);
    const exclude=(x,y)=>trace[x]!==undefined && Math.abs(y-trace[x])<=margin;
    if (cut===195) {
        const light=foreground(image,frame,224,exclude,path);
        if (light && secondLine(light,width,height,frame.left)) return true;
    }
    let residual=foreground(image,frame,cut,exclude,path);
    if (!residual) {
        const clean=denseRuling(image,frame,cut) || fadedGrid(image,frame);
        if (clean) residual=foreground(clean,frame,cut,exclude,path);
        else if (cut===195) {
            const ruled=repeatedRule(image,frame);
            if (ruled) {
                const leftover=foreground(ruled,frame,cut,(x,y)=>y===trace[x]);
                if (!leftover) return true;
                let high=0,low=0,distant=0;
                for (let i=0;i<leftover.length;i++) {
                    const column=leftover[i];
                    const y=trace[i+frame.left];
                    const far=column.some(p=>y===undefined || Math.abs(p.y-y)>.5);
                    distant=far?distant+1:Math.max(0,distant-1);
                    high=column.some(p=>p.y<y)?high+1:Math.max(0,high-1);
                    low=column.some(p=>p.y>y)?low+1:Math.max(0,low-1);
                    if (distant>=8 || high>=12 || low>=12) return true;
                }
                return false;
            }
        }
    }
    // A crowded second pass is ambiguous, not evidence of an empty plot.
    if (!residual) return true;
    // Allow small grid holes but require higher coverage than the main trace.
    if (steepTail(residual,frame,path) || (cut===140 && otherDots(image,residual))) return true;
    const other=longestTrace(residual,Math.max(18,width*.055),3);
    if (!other) return false;
    const dx=other.at(-1).x-other[0].x;
    if (other.length<.87*dx) return false;
    const ys=other.map(p=>p.y);
    const dy=Math.max(...ys)-Math.min(...ys);
    // A break just before or after a plateau can leave a separate flat
    // stroke. Dropping it changes the time spent at rest. Also reject a
    // shorter detached tail beyond the apparent start or end of the line.
    if (other.at(-1).x<path[0].x || other[0].x>path.at(-1).x)
        return Math.hypot(dx,dy)>=Math.max(24,width*.06);
    return Math.hypot(dx,dy)>=Math.max(28,Math.max(width,height)*.09);
}

// Recover only a repeated, filled dot style. A straight segment alone
// cannot tell us how many samples the worksheet printed along it.
const ring=Array.from({length:24},(_,i)=>[Math.cos(i*Math.PI/12),Math.sin(i*Math.PI/12)]);
function dotTools({gray,width,height}) {
    function sample(x,y) {
        if (x<0 || y<0 || x>=width-1 || y>=height-1) return 255;
        const i=x|0,j=y|0,k=i+j*width,a=x-i,b=y-j;
        return (1-b)*((1-a)*gray[k]+a*gray[k+1])+b*((1-a)*gray[k+width]+a*gray[k+width+1]);
    }
    // Measure the edge in directions away from the plotted stroke.
    // Tick marks and crosshairs have uneven radii. Rings have a pale core.
    function disk(x,y,neighbors) {
        const rays=neighbors.map(p=>{
            const dx=p.x-x,dy=p.y-y,n=Math.hypot(dx,dy);
            return [dx/n,dy/n];
        });
        const radii=[];
        // A dark dot on a mid-gray grid still has a distinct edge. Use
        // local contrast so the grid cannot turn a disk into a cross.
        const edge=Math.min(148,sample(x,y)+80);
        for (const [u,v] of ring) {
            if (rays.some(([a,b])=>u*a+v*b>.84)) continue;
            let r=1.8;
            if (sample(x+u*r,y+v*r)>edge) return;
            while (r<10 && sample(x+u*r,y+v*r)<=edge) r+=1/3;
            radii.push(r-1/6);
        }
        const radius=radii.reduce((s,d)=>s+d,0)/radii.length;
        if (radius<2.7 || radius>9 || radii.some(d=>Math.abs(d-radius)>.8)) return;
        const core=radius*.45,limit=sample(x,y)+40;
        if (ring.some(([u,v])=>sample(x+u*core,y+v*core)>limit)) return;
        const variance=radii.reduce((s,d)=>s+(d-radius)**2,0)/radii.length;
        return {x,y,radius,variance};
    }
    // The fitted line may pass slightly off center. Fit at half pixels
    // and retain the most circular candidate in a two-pixel neighborhood.
    function best(x,y,neighbors) {
        let chosen;
        x=Math.round(x*2)/2;
        y=Math.round(y*2)/2;
        for (let a=x-1;a<=x+1;a+=.5) for (let b=y-1;b<=y+1;b+=.5) {
            const d=disk(a,b,neighbors);
            if (d && (!chosen || d.variance<chosen.variance)) chosen=d;
        }
        return chosen;
    }
    return {best,sample};
}

// Repeated filled markers away from the proposed path can be a separate
// series. Do not guess which dots should be connected or in what order.
function otherDots(image,columns) {
    const {best,sample}=dotTools(image);
    const dots=[];
    for (const col of columns) for (const {x,y,thickness:t} of col) {
        if (t<6 || t>18 || sample(x-t*.35,y)>148 || sample(x+t*.35,y)>148 ||
            sample(x-t*.65,y)<148 || sample(x+t*.65,y)<148) continue;
        const dot=best(x,y,[]);
        // Pixelated disks vary more than dots we would add to the line.
        // This is a reason to hold, never a reason to insert a point.
        if (!dot || dot.variance>.15 || dots.some(p=>Math.abs(p.x-dot.x)<2)) continue;
        if (dots.some(p=>Math.abs(p.x-dot.x)>4*dot.radius && Math.abs(p.radius-dot.radius)<dot.radius*.12))
            return true;
        dots.push(dot);
    }
    return false;
}

function printedDots(image,points) {
    const {best,sample}=dotTools(image);
    const markers=points.map((p,i)=>best(p.x,p.y,[points[i-1],points[i+1]].filter(Boolean)));
    const dots=markers.filter(Boolean);
    // A trace ending inside the plot stops at the outside edge of a dot.
    // Look one radius back along the line for a second matching disk. This
    // confirms the marker style without treating a lone tick as a sample.
    if (dots.length===1 && dots[0].variance<=.05) {
        for (const i of [0,points.length-1]) {
            if (markers[i]) continue;
            const a=points[i],b=points[i?i-1:1];
            const offset=Math.sign(b.x-a.x)*(dots[0].radius-.5);
            const d=best(a.x+offset,a.y+offset*(b.y-a.y)/(b.x-a.x),[b]);
            if (d && d.variance<=.05 && Math.abs(d.radius-dots[0].radius)<=dots[0].radius*.11) dots.push(d);
        }
    }
    if (dots.length<2) return points;
    const radius=dots.reduce((sum,d)=>sum+d.radius,0)/dots.length;
    const matches=d=>Math.abs(d.radius-radius)<=radius*.11;
    if (!dots.every(matches)) return points;
    const result=[points[0]],margin=5*radius;
    for (let i=1;i<points.length;i++) {
        const a=points[i-1],b=points[i],dx=b.x-a.x,dy=b.y-a.y,n=Math.hypot(dx,dy);
        const step=.63*radius/n;
        for (let t=margin;t<n-margin;t+=1.5) {
            const x=a.x+dx*t/n,y=a.y+dy*t/n;
            if (sample(x-dy*step,y+dx*step)>148 || sample(x+dy*step,y-dx*step)>148) continue;
            const d=best(x,y,[a,b]);
            if (!d || !matches(d) || d.variance>.05) continue;
            // Project onto the existing segment so a dot never creates a bend.
            const along=((d.x-a.x)*dx+(d.y-a.y)*dy)/(n*n);
            result.push({x:a.x+dx*along,y:a.y+dy*along});
            t+=margin;
        }
        result.push(b);
    }
    return result.length>20?points:result;
}

// Long vertical strokes are excluded from the one-value-per-X fit.
// An isolated jump at either end cannot be represented by one point.
// Ignore full-height rulings. A solid vertical drop to the baseline
// is ambiguous even if it might have been intended as a guide.
function terminalJump({gray,width},{left,top,right,bottom},points) {
    for (const p of [points[0],points.at(-1)]) {
        const start=Math.max(left+3,Math.round(p.x)-4);
        const end=Math.min(right,Math.round(p.x)+4);
        for (let x=start;x<=end;x++) {
            let lo=Math.round(p.y),hi=lo;
            while (lo>top && gray[(lo-1)*width+x]<=140) lo--;
            while (hi<bottom && gray[(hi+1)*width+x]<=140) hi++;
            if (hi-lo<.92*(bottom-top) && hi-lo>=Math.max(24,(bottom-top)*.16)) return true;
        }
    }
    return false;
}

export function graphScan(image,frameOverride=null) {
    const {width,height,gray}=image || {};
    if (![width,height].every(n=>Number.isInteger(n) && n>=48 && n<=960) ||
        !(gray instanceof Uint8Array) || gray.length!==width*height) return null;
    const frame=frameOverride??plotFrame(image);
    if (!frame || ![frame.left,frame.right,frame.top,frame.bottom].every(Number.isInteger) ||
        frame.left<0 || frame.top<0 || frame.right>=width || frame.bottom>=height ||
        frame.right-frame.left<50 || frame.bottom-frame.top<35) return null;
    for (const cut of [140,185]) {
        const columns=foreground(image,frame,cut);
        const path=columns && longestTrace(columns);
        const points=path && corners(path,frame,image);
        if (points) {
            // At the lighter threshold, dark grid lines can hide a separate
            // stroke. Require both passes to agree that no such line remains.
            if (otherStroke(image,frame,path,195) || otherStroke(image,frame,path,140) ||
                terminalJump(image,frame,points)) return null;
            return {frame,points:printedDots(image,points)};
        }
    }
    return null;
}

export function scaledTrace(trace,model) {
    const {left,top,right,bottom}=trace.frame;
    let between;
    const betweenMessage='A point falls between tick marks. Adjust the scale or add subdivisions.';
    function value(pixel,start,end,axis,index,key) {
        const min=Number(axis.min),max=Number(axis.max);
        const step=Number(axis.step)/Number(axis.divisions??1);
        const n=Math.round((max-min)/step);
        if (!(step>0 && Number.isFinite(step) && n>=1 && n<=40) ||
            Math.abs(n*step-(max-min))>1e-7 || !Number.isFinite(pixel) || start===end)
            throw Error('Check the range, intervals and subdivisions on both axes.');
        const offset=(pixel-start)/(end-start)*n;
        const tick=Math.round(offset);
        // A third of a wide tick can change a clear reading. At a bend,
        // allow two pixels for the stroke or 5% of the tick interval,
        // whichever is larger. A marker or the axis can obscure an endpoint.
        const miss=Math.abs(offset-tick);
        const interior=index>0 && index<trace.points.length-1;
        if (miss>.34 || interior && miss>.05 && miss*Math.abs(end-start)/n>2) {
            const at=t=>Number((min+t*step).toFixed(3));
            const issue={index,key,lo:at(Math.floor(offset)),hi:at(Math.ceil(offset))};
            const error=Object.assign(Error(betweenMessage),{issue});
            if (miss>.34) throw error;
            between??=error;
        }
        return Number((min+tick*step).toFixed(3));
    }
    const points=trace.points.map((p,i)=>({
        x:value(p.x,left,right,model.x,i,'X'),y:value(p.y,bottom,top,model.y,i,'Y'),label:''
    }));
    const shared=points.findIndex((p,i)=>i && p.x<=points[i-1].x);
    if (shared>0)
        throw Object.assign(Error('Two points share one X tick. Add subdivisions or enter the points by hand.'),
            {issue:{index:shared,key:'X',shared:true}});
    if (between) throw between;
    return points;
}

// Mixed antialiasing can leave just two mid-gray rows from an otherwise
// pale rectangular lattice. Match an exact printed tone in both directions
// and retain anything darker, even a short second stroke over a rule.
function repeatedRule(image,{left,top,right,bottom}) {
    const {width,gray}=image;
    let tone;
    const cleaned=gray.slice();
    for (const vertical of [true,false]) {
        const [lo,hi,a,b]=vertical?[left,right,top,bottom]:[top,bottom,left,right];
        const lines=rules(image,vertical,232).filter(r=>r.at>lo+3 && r.at<hi-3 && r.lo<=a+3 && r.hi>=b-3);
        const pitch=(hi-lo)/(lines.length+1);
        if (lines.length<5 || pitch<12) return;
        if (!vertical) for (let y=lo;y<=lo+2;y++) {
            let count=0;
            for (let x=a;x<=b;x++) if (gray[y*width+x]<=195) count++;
            if (count>=(b-a)*.74) return;
        }
        let single=0,pale=0;
        for (const [i,{start,end}] of lines.entries()) {
            if (end-start>2 || Math.abs((start+end)/2-lo-(i+1)*pitch)>Math.min(2.5,pitch*.08)) return;
            const step=vertical?1:width;
            const levels=new Uint16Array(256);
            let medium=0;
            const at=v=>vertical?v*width+start:start*width+v;
            for (let v=a;v<=b;v++) {
                const k=at(v);
                let darkest=gray[k];
                for (let j=1;j<=end-start;j++) darkest=Math.min(darkest,gray[k+j*step]);
                levels[darkest]++;
                if (darkest<=195) medium++;
            }
            if (medium<(b-a)*.25) {pale++;continue;}
            if (start!==end) return;
            if (tone===undefined) tone=levels.indexOf(Math.max(...levels));
            if (tone<172 || tone>195 || levels[tone]<(b-a)*.76) return;
            let run=0;
            for (let v=a;v<=b;v++) {
                const k=at(v);
                if (gray[k]===tone && gray[k-step]>195 && gray[k+step]>195) {cleaned[k]=255;run=0;}
                else if (++run>Math.max(10,(b-a)*.065)) return;
            }
            single++;
        }
        if (pale<2 || single<2) return;
    }
    return {...image,gray:cleaned};
}

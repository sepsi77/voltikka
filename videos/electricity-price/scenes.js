window.renderFrame = t => {
    if(t<5){character('opening',t);return}
    if(t>=Math.round(duration*24)/24-5){character('closing',Math.max(0,t-Math.round(duration*24)/24+5));return}
    const i=beats.findLastIndex(beat=>t>=beat.scene);
    const {title,screen:s,start,end,marks:m}=beats[i];
    const a=t-start, f=ease(a/(end-start));
    rect(0,0,1920,1080,ground);
    drawBeat(i,title,s,t,a,f,m);
    captions(t);
};

function drawBeat(i,title,s,t,a,f,m){
    const at=(n,d=.75)=>ease((t-m[n])/d);
    const show=(p,fn)=>{
        c.save(); c.globalAlpha=p; c.translate(0,25*(1-p)); fn(); c.restore();
    };
    if(i===0){
        const day=ease((t-m[1]-3.65)/.6);
        const laundry=at(1);
        const scale=1+f*.125;
        c.drawImage(art.village,1920*(1-scale),540*(1-scale),1920*scale,1080*scale);
        rect(0,0,1920,1080,'rgba(8,32,74,'+day*.22+')');
        snow(a+2,1.4*(1-day)+.03);
        const shade=c.createLinearGradient(0,0,1250,0);
        shade.addColorStop(0,'#081933df');shade.addColorStop(1,'#08193300');
        rect(0,0,1250,1080,shade);
        if(t<m[1]){
            put(s[0].split(' ').slice(0,3).join(' '),104,315,114,white,990);
            put(s[0].split(' ')[3],104,448,114,white,990);
            put(s[0].split(' ')[4],104,582,114,white,990);
        }else{
            put(day<.5?s[1]:s[2],100,190,100,white,1160);
            show(laundry,()=>artAt('wash',458,541,540));
            show(at(3),()=>{rect(815,633,1020,150,'#13233bd9');put(title,1325,710,82,white,930,'center')});
        }
        return;
    }
    if(i===1){
        heading(title);
        artAt('wash',475,535,635+f*22);
        put(s[1],927,305,64,ink,900);
        for(let k=0;k<2;k++){
            const p=ease((t-m[1]-k*2.55+.25)/.7);
            show(p,()=>{
                put(beats[0].screen[k+1],925,422+k*146,46,ink,501,'left',false);
                put([4,12][k]+' snt',1805,422+k*146,95,k?fox:green,346,'right');
            });
        }
        line([[928,659],[1800,659]],'#768590',4,[3,13]);
        put(s[3],928,730,49,ink,876,'left',false);
        return;
    }
    if(i===2){
        heading(title);
        const p=at(3);
        c.save(); c.translate(445,534); c.rotate(-Math.PI/2);
        disc(0,0,264,ink);disc(0,0,252,white);
        c.beginPath(); c.moveTo(0,0); c.arc(0,0,245,0,Math.PI*.5*p);c.fillStyle='#bee3d6';c.fill();
        for(let j=0;j<60;j++){
            line([[j%5?222:201,0],[233,0]],ink,j%5?4:10);
            c.rotate(Math.PI/30);
        }
        line([[0,0],[125,0]],ink,19);
        c.rotate(p*Math.PI/2);
        line([[-33,0],[192,0]],fox,13);
        disc(0,0,19,fox); c.restore();
        put(s[1],888,368,82,ink,893);
        for(let k=0;k<4;k++){
            const x=888+227*k;
            const b=ease((t-m[1]-.33*k)/.4);
            line([[x,508],[x+188*b,508]],k===0?green:blue,14);
            show(b,()=>put('08.'+String(k*15).padStart(2,'0'),x,464,51,blue,191));
        }
        show(p,()=>{put(s[2],888,626,80,green,905);put(s[3],888,736,52,ink,900,'left',false)});
        return;
    }
    if(i===3){
        const two=at(3), three=at(5), cleared=at(4);
        heading(s[0]);
        put(s[2],1810,242,48,blue,650,'right',false);
        const base=746;
        for(const [k,bid] of [2,5,9].entries()){
            const x=145+328*k;
            const h=bid*44*ease((t-m[1]-.42*k)/.75);
            const active=k<2||three>.5;
            const color=two===0?blue:active?(three>.5?fox:green):'#bcc6ca';
            rect(x,base-h,265,h,color);
            if(h>1)put(bid+'',x+132,base-h-51,77,ink,260,'center');
            put('1 kWh',x+132,800,48,ink,240,'center',false);
        }
        line([[107,base],[1101,base]],ink,6);
        put('snt/kWh',116,289,48,ink,610,'left',false);
        if(t<m[3]){
            put(s[1].split(' ')[0],1193,426,74);
            put('2, 5, 9 snt/kWh',1193,544,76,blue,652);
        }
        show(two,()=>put(s[three>.5?5:3],1193,368,76,ink,630));
        show(cleared,()=>{
            const y=base-(5+4*three)*44;
            line([[110,y],[110+(700+321*three)*cleared,y]],ink,7,[17,14]);
            put(s[three>.5?6:4],1193,543,111,three>.5?fox:green,630);
            put(title,1193,684,57,ink,648,'left',false);
        });
        return;
    }
    if(i===4){
        heading(s[0]);artAt('map',1420,501,490);
        const full=at(2);
        show(at(1),()=>put(s[full>.5?3:1],114,356,73,ink,920));
        show(at(1),()=>{
            put(s[2],114,677,59,green,895,'left',false);
            const w=1170*at(1,1.45);
            line([[122,528],[122+w,528]],blue,13);
            for(let j=0;j<6;j++){
                const x=122+w*((a*.26+j/6)%1);
                if(x<1000||full<.5||j%2)line([[x-18,506],[x+8,528],[x-18,550]],green,12);
            }
        });
        show(full,()=>{
            line([[996,408],[996,500]],fox,21);
            line([[996,556],[996,632]],fox,21);
        });
        return;
    }
    if(i===5){
        heading(title);const windy=at(2);
        const fade=.45+.55*(1-windy);
        c.globalAlpha=fade;artAt('home',486,509,538);
        c.save();c.beginPath();c.rect(110,234,732,459);c.clip();snow(a+1,.08);c.restore();
        c.globalAlpha=1;
        turbine(1390,445,.88,Math.max(0,t-m[2]));
        turbine(1621,525,.57,Math.max(0,t-m[2]));
        put(windy<.5?s[0]:s[1],471,766,54,ink,797,'center');
        show(windy,()=>put(t<m[3]?s[2]:s[3],1410,766,55,green,857,'center'));
        return;
    }
    if(i===6){
        heading(title);
        const low=at(1,4), outage=at(2), supply=at(3);
        c.save();c.beginPath();c.moveTo(106,315);c.lineTo(326,653);c.lineTo(806,653);c.lineTo(910,315);c.clip();
        rect(104,300,837,395,'#dee9ee');
        for(let n=0;n<26;n++){
            const y=383+low*171+n*15;
            const wave=Array.from({length:58},(_,j)=>[102+15*j,y+5*Math.sin(j*.51+t*2+n)]);
            line(wave,n%3?'#357495':'#5098b5',17);
        }
        c.restore();
        line([[106,315],[326,653],[806,653],[910,315]],ink,10);
        put(low<.55?s[1]:s[0],509,766,55,blue,850,'center');
        show(outage,()=>{
            const x=1290;
            rect(x+204,310,68,331,ink);rect(x+202,345,73,33,ground);
            rect(x,482,345,172,ink);
            line([[x,482],[x+101,422],[x+101,482],[x+194,428],[x+194,482]],ink,14);
            for(let k=0;k<4;k++)rect(x+26+k*81,527,50,72,'#b5ccde');
            line([[1276,635],[1618,318]],fox,27);
            put(supply>.5?s[3]:s[2],1425,766,56,ink,831,'center');
        });
        if(supply)turbine(1100,513,.49,a);
        return;
    }
    if(i===7){
        heading(title);artAt('wash',446,526,510);
        for(let k=0;k<2;k++){
            const y=324+265*k;
            const p=at(1+k,1.7);
            show(p,()=>{
                put(s[k+1],838,y,65,ink,973);
                const points=[];
                for(let j=0;j<=12*p;j++){
                    const yy=y+119+(k?0:[32,32,-28,21,6,6,-38,-34,26,34,15,13,-18][j]);
                    points.push([841+78*j,yy]);
                    disc(841+78*j,yy,9,k?blue:green);
                }
                line(points,k?blue:green,10);
            });
        }
        return;
    }
    if(i===8){
        heading(title);
        [0,1,2,3,4].forEach((k)=>{
            const y=310+114*k;
            const p=k===0?1:ease((t-m[[0,1,2,2,3][k]]-(k===3?1.6:0))/.6);
            show(p,()=>{
                line([[140,y],[156,y+17],[190,y-25]],green,12);
                put(s[k],250,y,65,ink,1490,'left',false);
                if(k<4)line([[251,y+57],[1775,y+57]],'#94a3a8',3,[5,15]);
            });
        });
        return;
    }
    heading(t>=m[2]?s[3]:title);
    const back=at(4),car=at(1);
    artAt('wash',470+490*back,476,417+63*back);
    if(back<.5)put(s[0],478,758,67,green,811,'center');
    show(car*(1-back),()=>{
        artAt('car',1412,458,627);
        put(s[1],1412,676,55,ink,838,'center',false);
        put(s[2],1412,765,78,fox,838,'center');
    });
}

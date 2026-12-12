const slides=['assets/slide1.jpg','assets/slide2.jpg','assets/slide3.jpg'];
let current=0;
const hero=document.getElementById('hero-image');

if(hero){
const dots=[...document.querySelectorAll('.dot')];
function show(n){
current=(n+slides.length)%slides.length;
hero.src=slides[current];
dots.forEach((d,i)=>d.classList.toggle('active',i===current));
}
document.querySelector('.prev').onclick=()=>show(current-1);
document.querySelector('.next').onclick=()=>show(current+1);
dots.forEach((d,i)=>d.onclick=()=>show(i));
setInterval(()=>show(current+1),4500);
}

